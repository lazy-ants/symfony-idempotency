<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Fixtures;

use LazyAnts\IdempotencyBundle\LazyAntsIdempotencyBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * A complete little Symfony application that exists only to exercise the bundle for real.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $bundleConfig overrides for the lazy_ants_idempotency configuration
     */
    public function __construct(private readonly array $bundleConfig = [], private readonly string $id = 'default')
    {
        parent::__construct('test', true);
    }

    /**
     * The directory this kernel keeps its compiled container and its cache pool in.
     */
    public function workDir(): string
    {
        return sys_get_temp_dir().'/lazy-ants-idempotency/'.$this->id;
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new LazyAntsIdempotencyBundle();
    }

    public function getCacheDir(): string
    {
        return $this->workDir().'/cache';
    }

    public function getLogDir(): string
    {
        return $this->workDir().'/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => false],
            'lock' => 'in-memory',
            'cache' => ['pools' => ['idempotency.pool' => ['adapter' => 'cache.adapter.filesystem']]],
        ]);

        $container->extension('security', [
            'password_hashers' => ['Symfony\Component\Security\Core\User\InMemoryUser' => 'plaintext'],
            'providers' => ['users' => ['memory' => ['users' => [
                'alice' => ['password' => 'pw', 'roles' => ['ROLE_USER']],
                'bob' => ['password' => 'pw', 'roles' => ['ROLE_USER']],
            ]]]],
            'firewalls' => ['main' => ['stateless' => true, 'http_basic' => ['realm' => 'test'], 'provider' => 'users']],
        ]);

        $container->extension('lazy_ants_idempotency', ['cache_pool' => 'idempotency.pool'] + $this->bundleConfig);

        $container->services()
            ->set('logger', NullLogger::class)
            ->set('app.tenant_scope', TenantScopeResolver::class)
            ->set(CountingController::class)->public()->autowire()->tag('controller.service_arguments');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        foreach (['create', 'charge', 'fail', 'explode', 'reject', 'untouched'] as $action) {
            $routes->add($action, '/'.$action)->controller([CountingController::class, $action])->methods(['POST', 'PATCH', 'GET']);
        }
    }
}
