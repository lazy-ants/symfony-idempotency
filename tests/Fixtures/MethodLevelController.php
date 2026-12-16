<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Fixtures;

use LazyAnts\IdempotencyBundle\Attribute\Idempotent;

final class MethodLevelController
{
    #[Idempotent(required: true)]
    public function action(): void
    {
    }

    public function other(): void
    {
    }
}
