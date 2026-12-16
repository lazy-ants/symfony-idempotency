<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Scope;

use Symfony\Component\HttpFoundation\Request;

/**
 * One namespace for everyone. Only suitable for APIs with a single trusted client.
 */
final class GlobalScopeResolver implements ScopeResolver
{
    public function resolve(Request $request): string
    {
        return 'global';
    }
}
