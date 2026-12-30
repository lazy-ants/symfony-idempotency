<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Fixtures;

use Symfony\Component\HttpFoundation\Response;

/**
 * The shared part of several controllers: the action lives here, the attribute sits on the concrete class.
 */
abstract class AbstractCreateController
{
    public static int $runs = 0;

    public function create(): Response
    {
        return new Response('run '.++self::$runs, 201);
    }
}
