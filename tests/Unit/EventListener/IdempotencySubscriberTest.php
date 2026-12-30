<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Unit\EventListener;

use LazyAnts\IdempotencyBundle\Attribute\IdempotentResolver;
use LazyAnts\IdempotencyBundle\EventListener\IdempotencySubscriber;
use LazyAnts\IdempotencyBundle\Fingerprint\RequestFingerprinter;
use LazyAnts\IdempotencyBundle\Guard\IdempotencyGuard;
use LazyAnts\IdempotencyBundle\Key\KeyValidator;
use LazyAnts\IdempotencyBundle\Scope\GlobalScopeResolver;
use LazyAnts\IdempotencyBundle\Storage\CacheResponseStore;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\AbstractCreateController;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\CountingController;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\ForwardingController;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\InheritingController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ControllerResolver;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class IdempotencySubscriberTest extends TestCase
{
    private HttpKernel $kernel;
    private EventDispatcher $dispatcher;

    protected function setUp(): void
    {
        CountingController::$runs = 0;
        AbstractCreateController::$runs = 0;

        $guard = new IdempotencyGuard(new CacheResponseStore(new ArrayAdapter()), new LockFactory(new InMemoryStore()));
        $this->dispatcher = new EventDispatcher();
        $this->dispatcher->addSubscriber(new IdempotencySubscriber(
            new IdempotentResolver(),
            new KeyValidator(),
            new GlobalScopeResolver(),
            new RequestFingerprinter(),
            $guard,
            86400,
        ));
        // Stands in for the framework's error listener, which turns an exception into a 500 response.
        $this->dispatcher->addListener(KernelEvents::EXCEPTION, static function (ExceptionEvent $event): void {
            $event->setResponse(new Response('error', 500));
        });
        $this->kernel = new HttpKernel($this->dispatcher, new ControllerResolver(), new RequestStack(), new ArgumentResolver());
    }

    /**
     * @param array<string, string> $headers
     */
    private function send(string $action, string $body = '{"amount":100}', ?string $key = 'key-1', string $method = 'POST', array $headers = [], bool $catch = true): Response
    {
        $request = Request::create('/payments', $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
        $request->attributes->set('_controller', [CountingController::class, $action]);
        if (null !== $key) {
            $request->headers->set('Idempotency-Key', $key);
        }
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        return $this->kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, $catch);
    }

    public function testTheActionRunsOnceForRepeatedRequests(): void
    {
        $first = $this->send('create');
        $second = $this->send('create');
        $third = $this->send('create');

        self::assertSame(1, CountingController::$runs);
        self::assertSame($first->getContent(), $second->getContent());
        self::assertSame($first->getContent(), $third->getContent());
    }

    public function testTheFirstResponseIsNotMarkedAsReplayed(): void
    {
        self::assertFalse($this->send('create')->headers->has('Idempotency-Replayed'));
    }

    public function testRepeatedResponsesAreMarkedAsReplayed(): void
    {
        $this->send('create');

        $replay = $this->send('create');

        self::assertSame(201, $replay->getStatusCode());
        self::assertSame('true', $replay->headers->get('Idempotency-Replayed'));
        self::assertSame('/payments/1', $replay->headers->get('Location'));
    }

    public function testHeadersOutsideTheAllowListAreNotReplayed(): void
    {
        $first = $this->send('create');
        $replay = $this->send('create');

        self::assertSame('not replayed', $first->headers->get('X-Internal'));
        self::assertFalse($replay->headers->has('X-Internal'));
    }

    public function testADifferentKeyRunsTheActionAgain(): void
    {
        $this->send('create', key: 'key-1');
        $this->send('create', key: 'key-2');

        self::assertSame(2, CountingController::$runs);
    }

    public function testAReusedKeyWithADifferentBodyIsRejected(): void
    {
        $this->send('create', body: '{"amount":100}');

        $response = $this->send('create', body: '{"amount":999}');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(1, CountingController::$runs);
    }

    public function testARequestWithoutAKeyJustRunsWhenTheKeyIsOptional(): void
    {
        $this->send('create', key: null);
        $this->send('create', key: null);

        self::assertSame(2, CountingController::$runs);
    }

    public function testAMissingKeyIsRejectedWhenRequired(): void
    {
        $response = $this->send('charge', key: null);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(0, CountingController::$runs);
        self::assertStringContainsString('required', (string) $response->getContent());
    }

    public function testARequiredEndpointStillWorksWithAKey(): void
    {
        self::assertSame(201, $this->send('charge')->getStatusCode());
    }

    public function testAMalformedKeyIsRejectedBeforeTheActionRuns(): void
    {
        $response = $this->send('create', key: 'not valid!');

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(0, CountingController::$runs);
    }

    public function testAnEmptyKeyIsRejected(): void
    {
        self::assertSame(400, $this->send('create', key: '')->getStatusCode());
    }

    public function testUnmarkedControllersAreLeftAlone(): void
    {
        $this->send('untouched');
        $this->send('untouched');

        self::assertSame(2, CountingController::$runs);
    }

    public function testSafeMethodsAreNeverIntercepted(): void
    {
        $this->send('create', method: 'GET');
        $this->send('create', method: 'GET');

        self::assertSame(2, CountingController::$runs);
    }

    public function testPatchIsCoveredToo(): void
    {
        $this->send('create', method: 'PATCH');
        $this->send('create', method: 'PATCH');

        self::assertSame(1, CountingController::$runs);
    }

    public function testServerErrorsAreNotStoredSoTheClientCanRetry(): void
    {
        $this->send('fail');
        $this->send('fail');

        self::assertSame(2, CountingController::$runs);
    }

    public function testClientErrorsAreReplayed(): void
    {
        $this->send('reject');
        $replay = $this->send('reject');

        self::assertSame(1, CountingController::$runs);
        self::assertSame(422, $replay->getStatusCode());
    }

    public function testAnExceptionReleasesTheKeySoARetryCanRun(): void
    {
        $this->send('explode');
        $this->send('explode');

        self::assertSame(2, CountingController::$runs);
    }

    public function testAnExceptionThatEscapesTheKernelStillReleasesTheLock(): void
    {
        try {
            $this->send('explode', catch: false);
            self::fail('The exception should propagate when not caught.');
        } catch (\RuntimeException) {
        }

        // The listener was told through kernel.exception, so a retry is not stuck behind a 409.
        self::assertNotSame(409, $this->send('create', key: 'key-1')->getStatusCode());
    }

    public function testSubRequestsAreIgnored(): void
    {
        $request = Request::create('/inner', 'POST');
        $request->attributes->set('_controller', [CountingController::class, 'create']);
        $request->headers->set('Idempotency-Key', 'key-1');

        $this->kernel->handle($request, HttpKernelInterface::SUB_REQUEST);
        $this->kernel->handle(clone $request, HttpKernelInterface::SUB_REQUEST);

        self::assertSame(2, CountingController::$runs);
    }

    public function testAnActionInheritedFromABaseClassRunsOnce(): void
    {
        $this->sendTo([new InheritingController(), 'create']);
        $replay = $this->sendTo([new InheritingController(), 'create']);

        self::assertSame(1, AbstractCreateController::$runs);
        self::assertSame('true', $replay->headers->get('Idempotency-Replayed'));
    }

    public function testAnInheritedActionRequiresTheKeyWhenItsClassSaysSo(): void
    {
        self::assertSame(400, $this->sendTo([new InheritingController(), 'create'], key: null)->getStatusCode());
        self::assertSame(0, AbstractCreateController::$runs);
    }

    public function testASubRequestDoesNotFinishTheRequestItWasCopiedFrom(): void
    {
        $controller = $this->forwardTo(static fn (): Response => new Response('inner'));

        $response = $this->sendTo([$controller, 'forward']);

        self::assertSame('outer', $response->getContent());
        self::assertSame(409, $controller->retry?->getStatusCode(), 'The first request was still running.');
        self::assertSame('outer', $this->sendTo([$controller, 'forward'])->getContent());
        self::assertSame(1, $controller->runs);
    }

    public function testAFailedSubRequestDoesNotReleaseTheKeyOfTheRequestItWasCopiedFrom(): void
    {
        $controller = $this->forwardTo(static fn (): Response => throw new \RuntimeException('inner failed'));

        $this->sendTo([$controller, 'forward']);

        self::assertSame(409, $controller->retry?->getStatusCode(), 'The first request was still running.');
        self::assertSame(1, $controller->runs);
    }

    /**
     * @param \Closure(): Response $inner
     */
    private function forwardTo(\Closure $inner): ForwardingController
    {
        $controller = null;
        $controller = new ForwardingController($this->kernel, $inner, function () use (&$controller): Response {
            \assert($controller instanceof ForwardingController);

            return $this->sendTo([$controller, 'forward']);
        });

        return $controller;
    }

    /**
     * @param array{object, string} $controller
     */
    private function sendTo(array $controller, ?string $key = 'key-1'): Response
    {
        $request = Request::create('/payments', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"amount":100}');
        $request->attributes->set('_controller', $controller);
        if (null !== $key) {
            $request->headers->set('Idempotency-Key', $key);
        }

        return $this->kernel->handle($request);
    }
}
