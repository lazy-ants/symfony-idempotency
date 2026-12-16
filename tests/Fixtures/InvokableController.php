<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Fixtures;

use LazyAnts\IdempotencyBundle\Attribute\Idempotent;

#[Idempotent(ttl: 300)]
final class InvokableController
{
    public function __invoke(): void
    {
    }
}
