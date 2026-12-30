<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Fixtures;

use LazyAnts\IdempotencyBundle\Attribute\Idempotent;

#[Idempotent(ttl: 500, required: true)]
final class InheritingController extends AbstractCreateController
{
}
