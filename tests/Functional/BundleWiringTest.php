<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Functional;

use LazyAnts\IdempotencyBundle\EventListener\IdempotencySubscriber;
use LazyAnts\IdempotencyBundle\Scope\GlobalScopeResolver;
use LazyAnts\IdempotencyBundle\Scope\ScopeResolver;
use LazyAnts\IdempotencyBundle\Scope\SecurityScopeResolver;
use LazyAnts\IdempotencyBundle\Storage\CacheResponseStore;
use LazyAnts\IdempotencyBundle\Storage\ResponseStore;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\CountingController;

final class BundleWiringTest extends KernelTestCase
{
    public function testTheSubscriberIsRegisteredWithTheKernel(): void
    {
        $this->boot();

        self::assertInstanceOf(IdempotencySubscriber::class, $this->service('lazy_ants_idempotency.subscriber'));
    }

    public function testTheDefaultScopeSeparatesUsers(): void
    {
        $this->boot();

        self::assertInstanceOf(SecurityScopeResolver::class, $this->service('lazy_ants_idempotency.scope'));
    }

    public function testTheGlobalScopeCanBeChosen(): void
    {
        $this->boot(['scope' => 'global']);

        self::assertInstanceOf(GlobalScopeResolver::class, $this->service('lazy_ants_idempotency.scope'));
    }

    public function testTheStoreUsesTheConfiguredPool(): void
    {
        $this->boot();

        self::assertInstanceOf(CacheResponseStore::class, $this->service('lazy_ants_idempotency.store'));
    }

    public function testAnEndToEndRequestIsReplayed(): void
    {
        $this->boot(['scope' => 'global']);

        $first = $this->send('/create');
        $second = $this->send('/create');

        self::assertSame(1, CountingController::$runs);
        self::assertSame(201, $second->getStatusCode());
        self::assertSame($first->getContent(), $second->getContent());
        self::assertSame('true', $second->headers->get('Idempotency-Replayed'));
    }

    public function testTheInterfacesCanBeAutowired(): void
    {
        $this->boot();

        self::assertInstanceOf(CacheResponseStore::class, $this->service(ResponseStore::class));
        self::assertInstanceOf(SecurityScopeResolver::class, $this->service(ScopeResolver::class));
    }
}
