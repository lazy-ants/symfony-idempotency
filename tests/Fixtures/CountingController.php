<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Fixtures;

use LazyAnts\IdempotencyBundle\Attribute\Idempotent;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts how many times an action really ran, which is what idempotency is about.
 */
final class CountingController
{
    public static int $runs = 0;

    #[Idempotent(ttl: 120)]
    public function create(): Response
    {
        ++self::$runs;

        return new JsonResponse(['id' => self::$runs], 201, ['Location' => '/payments/'.self::$runs, 'X-Internal' => 'not replayed']);
    }

    #[Idempotent(required: true)]
    public function charge(): Response
    {
        ++self::$runs;

        return new JsonResponse(['charged' => true], 201);
    }

    #[Idempotent]
    public function fail(): Response
    {
        ++self::$runs;

        return new JsonResponse(['error' => 'down'], 503);
    }

    #[Idempotent]
    public function explode(): Response
    {
        ++self::$runs;

        throw new \RuntimeException('boom');
    }

    #[Idempotent]
    public function reject(): Response
    {
        ++self::$runs;

        return new JsonResponse(['error' => 'invalid'], 422);
    }

    public function untouched(): Response
    {
        ++self::$runs;

        return new JsonResponse(['ok' => true]);
    }
}
