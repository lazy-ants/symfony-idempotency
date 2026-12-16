<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Functional;

use LazyAnts\IdempotencyBundle\Tests\Fixtures\CountingController;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\TenantScopeResolver;

final class CustomScopeTest extends KernelTestCase
{
    protected function setUp(): void
    {
        $this->boot(['scope' => 'custom', 'scope_resolver' => 'app.tenant_scope']);
    }

    public function testTheConfiguredResolverIsUsed(): void
    {
        self::assertInstanceOf(TenantScopeResolver::class, $this->service('app.tenant_scope'));
    }

    public function testUsersOfOneTenantShareKeys(): void
    {
        $this->send('/create', key: 'k', user: 'alice', headers: ['X-Tenant' => 'acme']);
        $replay = $this->send('/create', key: 'k', user: 'bob', headers: ['X-Tenant' => 'acme']);

        self::assertSame(1, CountingController::$runs);
        self::assertSame('true', $replay->headers->get('Idempotency-Replayed'));
    }

    public function testTenantsDoNotShareKeys(): void
    {
        $this->send('/create', key: 'k', headers: ['X-Tenant' => 'acme']);
        $other = $this->send('/create', key: 'k', headers: ['X-Tenant' => 'globex']);

        self::assertSame(2, CountingController::$runs);
        self::assertFalse($other->headers->has('Idempotency-Replayed'));
    }

    public function testRequestsWithoutATenantShareTheFallbackScope(): void
    {
        $this->send('/create', key: 'k');
        $this->send('/create', key: 'k');

        self::assertSame(1, CountingController::$runs);
    }
}
