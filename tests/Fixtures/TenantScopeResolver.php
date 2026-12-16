<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Fixtures;

use LazyAnts\IdempotencyBundle\Scope\ScopeResolver;
use Symfony\Component\HttpFoundation\Request;

/**
 * Keys belong to a tenant, whoever inside that tenant sent them.
 */
final class TenantScopeResolver implements ScopeResolver
{
    public function resolve(Request $request): string
    {
        return 'tenant:'.(string) $request->headers->get('X-Tenant', 'none');
    }
}
