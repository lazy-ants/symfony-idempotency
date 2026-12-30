<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\EventListener;

use LazyAnts\IdempotencyBundle\Attribute\Idempotent;
use LazyAnts\IdempotencyBundle\Attribute\IdempotentResolver;
use LazyAnts\IdempotencyBundle\Exception\InvalidKeyException;
use LazyAnts\IdempotencyBundle\Fingerprint\RequestFingerprinter;
use LazyAnts\IdempotencyBundle\Guard\IdempotencyGuard;
use LazyAnts\IdempotencyBundle\Key\KeyValidator;
use LazyAnts\IdempotencyBundle\Scope\ScopeResolver;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Wires the guard into the request lifecycle for controllers marked with #[Idempotent].
 */
final class IdempotencySubscriber implements EventSubscriberInterface
{
    public const HEADER = 'Idempotency-Key';

    private const ATTRIBUTE = '_idempotency';

    /**
     * Methods that can change state and are not idempotent by definition.
     */
    private const METHODS = ['POST', 'PATCH'];

    public function __construct(
        private readonly IdempotentResolver $resolver,
        private readonly KeyValidator $validator,
        private readonly ScopeResolver $scopes,
        private readonly RequestFingerprinter $fingerprinter,
        private readonly IdempotencyGuard $guard,
        private readonly int $defaultTtl = 86400,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Late enough that routing has chosen the controller, early enough that a replay skips argument resolution side effects.
            KernelEvents::CONTROLLER => ['onController', -10],
            KernelEvents::RESPONSE => ['onResponse', 64],
            KernelEvents::EXCEPTION => ['onException', 64],
            KernelEvents::TERMINATE => ['onTerminate', 64],
        ];
    }

    public function onController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !\in_array($request->getMethod(), self::METHODS, true)) {
            return;
        }

        $idempotent = $this->resolver->resolve($event->getControllerReflector(), self::controllerClass($event->getController()));
        if (!$idempotent instanceof Idempotent) {
            return;
        }

        $header = $request->headers->get(self::HEADER);
        if (null === $header) {
            if ($idempotent->required) {
                $this->shortCircuit($event, self::problem(400, 'The Idempotency-Key header is required for this endpoint.'));
            }

            return;
        }

        try {
            $key = $this->validator->validate($header);
        } catch (InvalidKeyException $e) {
            $this->shortCircuit($event, self::problem(400, $e->getMessage()));

            return;
        }

        $scope = $this->scopes->resolve($request);
        $fingerprint = $this->fingerprinter->fingerprint($request);
        $ttl = $idempotent->ttl ?? $this->defaultTtl;

        $attempt = $this->guard->begin($scope, $key, $fingerprint);
        if (!$attempt->shouldRun()) {
            $this->shortCircuit($event, $attempt->response ?? self::problem(500, 'Idempotency guard returned no decision.'));

            return;
        }

        $request->attributes->set(self::ATTRIBUTE, new PendingIdempotency($scope, $key, $fingerprint, $attempt, $ttl));
    }

    public function onResponse(ResponseEvent $event): void
    {
        // A sub-request made from a copy of the main request carries its attributes, but it does not finish it.
        $pending = $event->isMainRequest() ? $this->pending($event->getRequest()) : null;
        if (null === $pending) {
            return;
        }

        $event->getRequest()->attributes->remove(self::ATTRIBUTE);

        $this->guard->complete($pending->scope, $pending->key, $pending->fingerprint, $pending->attempt, $event->getResponse(), $pending->ttl);
    }

    public function onException(ExceptionEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->abandon($event->getRequest());
        }
    }

    public function onTerminate(TerminateEvent $event): void
    {
        // Reached only when no response event completed the attempt, so the lock must not outlive the request.
        $this->abandon($event->getRequest());
    }

    /**
     * @return class-string|null
     */
    private static function controllerClass(callable $controller): ?string
    {
        if (\is_array($controller)) {
            return \is_object($controller[0]) ? $controller[0]::class : $controller[0];
        }

        return \is_object($controller) && !$controller instanceof \Closure ? $controller::class : null;
    }

    private function abandon(Request $request): void
    {
        $pending = $this->pending($request);
        if (null === $pending) {
            return;
        }

        $request->attributes->remove(self::ATTRIBUTE);
        $this->guard->abandon($pending->attempt);
    }

    private function pending(Request $request): ?PendingIdempotency
    {
        $pending = $request->attributes->get(self::ATTRIBUTE);

        return $pending instanceof PendingIdempotency ? $pending : null;
    }

    private function shortCircuit(ControllerEvent $event, Response $response): void
    {
        $event->setController(static fn (): Response => $response);
    }

    private static function problem(int $status, string $detail): JsonResponse
    {
        $response = new JsonResponse(['status' => $status, 'title' => Response::$statusTexts[$status] ?? 'Error', 'detail' => $detail], $status);
        $response->headers->set('Content-Type', 'application/problem+json');

        return $response;
    }
}
