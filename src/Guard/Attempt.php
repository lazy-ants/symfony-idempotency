<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Guard;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\LockInterface;

/**
 * What the guard decided for one request: answer straight away with {@see $response},
 * or let the action run while {@see $lock} is held.
 */
final class Attempt
{
    private function __construct(
        public readonly ?Response $response,
        public readonly ?LockInterface $lock,
        public readonly bool $replayed,
    ) {
    }

    public static function proceed(LockInterface $lock): self
    {
        return new self(null, $lock, false);
    }

    public static function replay(Response $response): self
    {
        return new self($response, null, true);
    }

    public static function reject(Response $response): self
    {
        return new self($response, null, false);
    }

    public function shouldRun(): bool
    {
        return null === $this->response;
    }
}
