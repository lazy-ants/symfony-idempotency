<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Functional;

use LazyAnts\IdempotencyBundle\Guard\IdempotencyGuard;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\CountingController;

final class EndToEndTest extends KernelTestCase
{
    public function testTwoUsersMayPickTheSameKeyWithoutSeeingEachOther(): void
    {
        $this->boot();

        $alice = $this->send('/create', key: 'shared', user: 'alice');
        $bob = $this->send('/create', key: 'shared', user: 'bob');

        self::assertSame(2, CountingController::$runs);
        self::assertNotSame($alice->getContent(), $bob->getContent());
        self::assertFalse($bob->headers->has('Idempotency-Replayed'));
    }

    public function testTheSameUserGetsTheirOwnResponseBack(): void
    {
        $this->boot();

        $first = $this->send('/create', key: 'shared', user: 'alice');
        $this->send('/create', key: 'shared', user: 'bob');
        $again = $this->send('/create', key: 'shared', user: 'alice');

        self::assertSame($first->getContent(), $again->getContent());
        self::assertSame('true', $again->headers->get('Idempotency-Replayed'));
    }

    public function testAnotherUsersKeyIsNeverRevealedThroughAMismatch(): void
    {
        $this->boot();
        $this->send('/create', key: 'secret-key', user: 'alice', body: '{"amount":100}');

        $bob = $this->send('/create', key: 'secret-key', user: 'bob', body: '{"amount":5}');

        self::assertSame(201, $bob->getStatusCode(), 'Bob must not learn that Alice used this key.');
    }

    public function testAnonymousCallersShareOneScope(): void
    {
        $this->boot(['scope' => 'security']);

        $this->send('/create', key: 'anon-key');
        $second = $this->send('/create', key: 'anon-key');

        self::assertSame(1, CountingController::$runs);
        self::assertSame('true', $second->headers->get('Idempotency-Replayed'));
    }

    public function testTheSameKeyOnAnotherEndpointWithTheSameBodyIsAMismatch(): void
    {
        $this->boot(['scope' => 'global']);
        $this->send('/create', key: 'k');

        $response = $this->send('/charge', key: 'k');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(1, CountingController::$runs);
    }

    public function testARetryDuringProcessingGetsA409WithRetryAfter(): void
    {
        $this->boot(['scope' => 'global']);
        $guard = $this->service('lazy_ants_idempotency.guard');
        self::assertInstanceOf(IdempotencyGuard::class, $guard);

        // Another worker is halfway through the same request.
        $request = \Symfony\Component\HttpFoundation\Request::create('/create', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"amount":100}');
        $fingerprint = (new \LazyAnts\IdempotencyBundle\Fingerprint\RequestFingerprinter())->fingerprint($request);
        $inFlight = $guard->begin('global', 'busy', $fingerprint);
        self::assertTrue($inFlight->shouldRun());

        $response = $this->send('/create', key: 'busy');

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('1', $response->headers->get('Retry-After'));
        self::assertSame(0, CountingController::$runs);

        $guard->abandon($inFlight);
        self::assertSame(201, $this->send('/create', key: 'busy')->getStatusCode());
    }

    public function testAServerErrorLeavesTheKeyFreeForARetry(): void
    {
        $this->boot(['scope' => 'global']);

        $first = $this->send('/fail', key: 'k');
        $second = $this->send('/fail', key: 'k');

        self::assertSame(503, $first->getStatusCode());
        self::assertSame(503, $second->getStatusCode());
        self::assertSame(2, CountingController::$runs);
    }

    public function testAnUncaughtExceptionLeavesTheKeyFreeForARetry(): void
    {
        $this->boot(['scope' => 'global']);

        try {
            $this->send('/explode', key: 'k');
        } catch (\RuntimeException) {
        }

        $this->expectException(\RuntimeException::class);
        $this->send('/explode', key: 'k');
    }

    public function testRejectionsAreProblemJson(): void
    {
        $this->boot(['scope' => 'global']);

        $response = $this->send('/charge', key: null);

        self::assertSame(400, $response->getStatusCode());
        self::assertStringStartsWith('application/problem+json', (string) $response->headers->get('Content-Type'));
        $body = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(400, $body['status']);
        self::assertArrayHasKey('detail', $body);
    }

    public function testClientErrorsAreReplayedToo(): void
    {
        $this->boot(['scope' => 'global']);

        $this->send('/reject', key: 'k');
        $replay = $this->send('/reject', key: 'k');

        self::assertSame(422, $replay->getStatusCode());
        self::assertSame(1, CountingController::$runs);
    }

    public function testGetRequestsAreNotTouchedEvenWithAKey(): void
    {
        $this->boot(['scope' => 'global']);

        $this->send('/create', key: 'k', method: 'GET');
        $this->send('/create', key: 'k', method: 'GET');

        self::assertSame(2, CountingController::$runs);
    }
}
