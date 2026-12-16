<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\EventListener;

use LazyAnts\IdempotencyBundle\Guard\Attempt;

/**
 * What the subscriber remembers about a request between running the controller and finishing the response.
 *
 * @internal
 */
final class PendingIdempotency
{
    public function __construct(
        public readonly string $scope,
        public readonly string $key,
        public readonly string $fingerprint,
        public readonly Attempt $attempt,
        public readonly int $ttl,
    ) {
    }
}
