<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Unit\Guard;

use LazyAnts\IdempotencyBundle\Guard\IdempotencyGuard;
use LazyAnts\IdempotencyBundle\Storage\CacheResponseStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;

/**
 * Two guards that share only a lock directory and a cache directory behave like two workers of one application.
 */
final class CrossWorkerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/lazy-ants-idempotency-workers-'.bin2hex(random_bytes(6));
        mkdir($this->dir.'/locks', 0o777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    private function worker(): IdempotencyGuard
    {
        return new IdempotencyGuard(
            new CacheResponseStore(new FilesystemAdapter('idempotency', 0, $this->dir.'/cache')),
            new LockFactory(new FlockStore($this->dir.'/locks')),
        );
    }

    public function testASecondWorkerIsTurnedAwayWhileTheFirstIsRunning(): void
    {
        $first = $this->worker()->begin('s', 'k', 'fp');

        $second = $this->worker()->begin('s', 'k', 'fp');

        self::assertTrue($first->shouldRun());
        self::assertSame(409, $second->response?->getStatusCode());
    }

    public function testASecondWorkerReplaysOnceTheFirstHasFinished(): void
    {
        $one = $this->worker();
        $attempt = $one->begin('s', 'k', 'fp');
        $one->complete('s', 'k', 'fp', $attempt, new Response('created', 201), 60);

        $replay = $this->worker()->begin('s', 'k', 'fp');

        self::assertTrue($replay->replayed);
        self::assertSame('created', $replay->response?->getContent());
    }

    public function testAnAbandonedRequestFreesTheKeyForTheOtherWorker(): void
    {
        $one = $this->worker();
        $attempt = $one->begin('s', 'k', 'fp');
        $one->abandon($attempt);

        self::assertTrue($this->worker()->begin('s', 'k', 'fp')->shouldRun());
    }

    public function testALostRequestFreesItsKeyWhenItsLockIsDestroyed(): void
    {
        $attempt = $this->worker()->begin('s', 'k', 'fp');
        self::assertTrue($attempt->shouldRun());

        // The worker died without completing; PHP destroying its lock object must not leave the key stuck.
        unset($attempt);
        gc_collect_cycles();

        self::assertTrue($this->worker()->begin('s', 'k', 'fp')->shouldRun());
    }

    public function testDifferentKeysDoNotBlockEachOtherAcrossWorkers(): void
    {
        $a = $this->worker()->begin('s', 'k1', 'fp');
        $b = $this->worker()->begin('s', 'k2', 'fp');

        self::assertTrue($a->shouldRun());
        self::assertTrue($b->shouldRun());
    }
}
