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
        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    /**
     * Kernels with the same configuration compile to the same container namespace. Before PHP 8.4 Symfony loads
     * lazy proxies of that namespace from the cache directory of the first kernel that registered an autoloader,
     * so the directories must outlive the test that created them and are removed once, when the process ends.
     */
    private static function removeWorkDirsAtExit(): void
    {
        static $registered = false;
        if ($registered) {
            return;
        }
        $registered = true;

        register_shutdown_function(static function (): void {
            (new Filesystem())->remove(sys_get_temp_dir().'/lazy-ants-idempotency');
        });
    }

    /**
     * @param array<string, mixed> $bundleConfig
     */
    protected function boot(array $bundleConfig = []): TestKernel
    {
        CountingController::$runs = 0;
        $this->kernel = new TestKernel($bundleConfig, bin2hex(random_bytes(6)));
        self::removeWorkDirsAtExit();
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
