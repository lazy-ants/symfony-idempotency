<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Key;

use LazyAnts\IdempotencyBundle\Exception\InvalidKeyException;

/**
 * Accepts the shapes clients really send (UUIDs, ULIDs, order numbers) and nothing that
 * could be abused in a cache key, a log line or a header.
 */
final class KeyValidator
{
    private const PATTERN = '/\A[A-Za-z0-9._:~\-]+\z/';

    public function __construct(private readonly int $maxLength = 255)
    {
        if ($maxLength < 1) {
            throw new \InvalidArgumentException('The maximum idempotency key length must be at least 1.');
        }
    }

    /**
     * @throws InvalidKeyException
     */
    public function validate(string $key): string
    {
        if ('' === $key) {
            throw new InvalidKeyException('The Idempotency-Key header must not be empty.');
        }

        if (\strlen($key) > $this->maxLength) {
            throw new InvalidKeyException(\sprintf('The Idempotency-Key header must be at most %d characters long.', $this->maxLength));
        }

        if (1 !== preg_match(self::PATTERN, $key)) {
            throw new InvalidKeyException('The Idempotency-Key header may only contain letters, digits and the characters . _ : ~ -');
        }

        return $key;
    }
}
