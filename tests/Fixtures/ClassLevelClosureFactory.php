<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Fixtures;

use LazyAnts\IdempotencyBundle\Attribute\Idempotent;

#[Idempotent(ttl: 400)]
final class ClassLevelClosureFactory
{
    public function make(): \Closure
    {
        return static fn () => null;
    }
}
