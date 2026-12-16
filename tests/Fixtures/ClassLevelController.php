<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Fixtures;

use LazyAnts\IdempotencyBundle\Attribute\Idempotent;

#[Idempotent(ttl: 100)]
final class ClassLevelController
{
    public function action(): void
    {
    }

    #[Idempotent(ttl: 200, required: true)]
    public function overridden(): void
    {
    }
}
