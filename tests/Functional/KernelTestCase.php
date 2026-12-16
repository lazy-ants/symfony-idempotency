<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Functional;

use LazyAnts\IdempotencyBundle\Tests\Fixtures\CountingController;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Boots a real application once per test and sends requests through the whole kernel.
 */
abstract class KernelTestCase extends TestCase
{
    private ?TestKernel $kernel = null;

    protected function tearDown(): void
    {
        if (null !== $this->kernel) {
            $this->kernel->shutdown();
            (new Filesystem())->remove($this->kernel->workDir());
            $this->kernel = null;
        }
    }

    /**
     * @param array<string, mixed> $bundleConfig
     */
    protected function boot(array $bundleConfig = []): TestKernel
    {
        CountingController::$runs = 0;
        $this->kernel = new TestKernel($bundleConfig, bin2hex(random_bytes(6)));
        $this->kernel->boot();

        return $this->kernel;
    }

    /**
     * Private services are only reachable through the test container.
     */
    protected function service(string $id): object
    {
        $this->kernel ??= $this->boot();

        $container = $this->kernel->getContainer()->get('test.service_container');
        \assert($container instanceof \Psr\Container\ContainerInterface);

        $service = $container->get($id);
        \assert(\is_object($service));

        return $service;
    }

    /**
     * @param array<string, string> $headers
     */
    protected function send(string $path, string $body = '{"amount":100}', ?string $key = 'key-1', string $method = 'POST', ?string $user = null, array $headers = []): Response
    {
        $this->kernel ??= $this->boot();

        $server = ['CONTENT_TYPE' => 'application/json'];
        if (null !== $user) {
            // The basic authenticator reads these server variables, not a header added afterwards.
            $server += ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => 'pw'];
        }
        $request = Request::create($path, $method, [], [], [], $server, $body);
        if (null !== $key) {
            $request->headers->set('Idempotency-Key', $key);
        }
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        $response = $this->kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, false);
        $this->kernel->terminate($request, $response);

        return $response;
    }
}
