<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Exception;

/**
 * The Idempotency-Key header is present but cannot be used as a key.
 */
final class InvalidKeyException extends \InvalidArgumentException
{
}
