<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Scope;

use Symfony\Component\HttpFoundation\Request;

/**
 * Decides whose keys these are. Two callers who happen to pick the same key must never see each other's responses.
 */
interface ScopeResolver
{
    public function resolve(Request $request): string;
}
