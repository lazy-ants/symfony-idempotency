<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Attribute;

/**
 * Makes a controller (or every action of a controller class) safely retryable
 * through the Idempotency-Key request header.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final class Idempotent
{
    /**
     * @param int|null $ttl      seconds a stored response stays replayable; null uses the configured default
     * @param bool     $required reject requests that arrive without an Idempotency-Key header
     */
    public function __construct(
        public readonly ?int $ttl = null,
        public readonly bool $required = false,
    ) {
        if (null !== $ttl && $ttl < 1) {
            throw new \InvalidArgumentException(\sprintf('The idempotency ttl must be at least 1 second, %d given.', $ttl));
        }
    }
}
