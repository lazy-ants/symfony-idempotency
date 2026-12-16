<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Unit\Guard;

use LazyAnts\IdempotencyBundle\Guard\IdempotencyGuard;
use LazyAnts\IdempotencyBundle\Storage\CacheResponseStore;
use LazyAnts\IdempotencyBundle\Storage\ResponseStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class IdempotencyGuardTest extends TestCase
{
    private ResponseStore $store;
    private LockFactory $locks;
    private IdempotencyGuard $guard;

    protected function setUp(): void
    {
        $this->store = new CacheResponseStore(new ArrayAdapter());
        $this->locks = new LockFactory(new InMemoryStore());
        $this->guard = new IdempotencyGuard($this->store, $this->locks);
    }

    public function testAFirstRequestRunsAndHoldsALock(): void
    {
        $attempt = $this->guard->begin('s', 'k', 'fp');

        self::assertTrue($attempt->shouldRun());
        self::assertNotNull($attempt->lock);
        self::assertTrue($attempt->lock->isAcquired());
    }

    public function testACompletedRequestIsReplayed(): void
    {
        $first = $this->guard->begin('s', 'k', 'fp');
        $this->guard->complete('s', 'k', 'fp', $first, new Response('created', 201, ['Location' => '/p/1']), 60);

        $second = $this->guard->begin('s', 'k', 'fp');

        self::assertFalse($second->shouldRun());
        self::assertTrue($second->replayed);
        self::assertSame(201, $second->response?->getStatusCode());
        self::assertSame('created', $second->response->getContent());
        self::assertSame('/p/1', $second->response->headers->get('Location'));
        self::assertSame('true', $second->response->headers->get('Idempotency-Replayed'));
    }

    public function testARetryWhileTheFirstIsRunningGetsA409(): void
    {
        $first = $this->guard->begin('s', 'k', 'fp');

        $second = $this->guard->begin('s', 'k', 'fp');

        self::assertFalse($second->shouldRun());
        self::assertFalse($second->replayed);
        self::assertSame(409, $second->response?->getStatusCode());
        self::assertSame('1', $second->response->headers->get('Retry-After'));
        self::assertStringStartsWith('application/problem+json', (string) $second->response->headers->get('Content-Type'));
        self::assertTrue($first->lock?->isAcquired());
    }

    public function testADifferentPayloadWithTheSameKeyGetsA422(): void
    {
        $first = $this->guard->begin('s', 'k', 'fp-1');
        $this->guard->complete('s', 'k', 'fp-1', $first, new Response('ok'), 60);

        $second = $this->guard->begin('s', 'k', 'fp-2');

        self::assertSame(422, $second->response?->getStatusCode());
        self::assertFalse($second->replayed);
    }

    public function testCompletingReleasesTheLock(): void
    {
        $first = $this->guard->begin('s', 'k', 'fp');
        $this->guard->complete('s', 'k', 'fp', $first, new Response('x', 500), 60);

        self::assertFalse($first->lock?->isAcquired());
    }

    public function testAServerErrorIsNotStoredSoTheClientCanRetry(): void
    {
        $first = $this->guard->begin('s', 'k', 'fp');
        $this->guard->complete('s', 'k', 'fp', $first, new Response('boom', 500), 60);

        $second = $this->guard->begin('s', 'k', 'fp');

        self::assertTrue($second->shouldRun());
    }

    public function testAClientErrorIsStoredAndReplayed(): void
    {
        $first = $this->guard->begin('s', 'k', 'fp');
        $this->guard->complete('s', 'k', 'fp', $first, new Response('invalid', 422), 60);

        $second = $this->guard->begin('s', 'k', 'fp');

        self::assertSame(422, $second->response?->getStatusCode());
        self::assertTrue($second->replayed);
    }

    public function testAbandoningReleasesTheLockAndStoresNothing(): void
    {
        $first = $this->guard->begin('s', 'k', 'fp');
        $this->guard->abandon($first);

        self::assertFalse($first->lock?->isAcquired());
        self::assertTrue($this->guard->begin('s', 'k', 'fp')->shouldRun());
    }

    public function testScopesDoNotShareKeys(): void
    {
        $a = $this->guard->begin('user-a', 'k', 'fp');
        $this->guard->complete('user-a', 'k', 'fp', $a, new Response('a'), 60);

        self::assertTrue($this->guard->begin('user-b', 'k', 'fp')->shouldRun());
    }

    public function testDifferentKeysRunIndependentlyAtTheSameTime(): void
    {
        $a = $this->guard->begin('s', 'k1', 'fp');
        $b = $this->guard->begin('s', 'k2', 'fp');

        self::assertTrue($a->shouldRun());
        self::assertTrue($b->shouldRun());
    }

    public function testAnOversizedResponseIsNotStored(): void
    {
        $guard = new IdempotencyGuard($this->store, $this->locks, maxBodyBytes: 4);
        $first = $guard->begin('s', 'k', 'fp');
        $guard->complete('s', 'k', 'fp', $first, new Response('too long'), 60);

        self::assertTrue($guard->begin('s', 'k', 'fp')->shouldRun());
    }

    public function testOnlyAllowListedHeadersAreReplayed(): void
    {
        $first = $this->guard->begin('s', 'k', 'fp');
        $this->guard->complete('s', 'k', 'fp', $first, new Response('x', 200, ['X-Internal' => 'secret', 'Location' => '/a']), 60);

        $replay = $this->guard->begin('s', 'k', 'fp')->response;

        self::assertFalse($replay?->headers->has('X-Internal'));
        self::assertSame('/a', $replay->headers->get('Location'));
    }

    public function testTheLockIsReleasedEvenWhenStoringFails(): void
    {
        $failing = new class implements ResponseStore {
            public function find(string $scope, string $key): ?\LazyAnts\IdempotencyBundle\Storage\StoredResponse
            {
                return null;
            }

            public function save(string $scope, string $key, \LazyAnts\IdempotencyBundle\Storage\StoredResponse $response, int $ttl): void
            {
                throw new \RuntimeException('cache down');
            }

            public function delete(string $scope, string $key): void
            {
            }
        };
        $guard = new IdempotencyGuard($failing, $this->locks);
        $attempt = $guard->begin('s', 'k', 'fp');

        try {
            $guard->complete('s', 'k', 'fp', $attempt, new Response('x'), 60);
            self::fail('The storage error should propagate.');
        } catch (\RuntimeException) {
        }

        self::assertFalse($attempt->lock?->isAcquired());
    }
}
