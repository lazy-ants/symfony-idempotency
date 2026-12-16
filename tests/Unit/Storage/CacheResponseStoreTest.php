<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Unit\Storage;

use LazyAnts\IdempotencyBundle\Storage\CacheResponseStore;
use LazyAnts\IdempotencyBundle\Storage\StoredResponse;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

final class CacheResponseStoreTest extends TestCase
{
    private ArrayAdapter $pool;
    private MockClock $clock;
    private CacheResponseStore $store;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-01-01 00:00:00');
        $this->pool = new ArrayAdapter(clock: $this->clock);
        $this->store = new CacheResponseStore($this->pool);
    }

    private function response(string $body = 'ok'): StoredResponse
    {
        return new StoredResponse('fp', 201, ['location' => ['/p/1']], $body);
    }

    public function testAMissingKeyIsNull(): void
    {
        self::assertNull($this->store->find('user-1', 'key-1'));
    }

    public function testReturnsWhatWasSaved(): void
    {
        $this->store->save('user-1', 'key-1', $this->response(), 60);

        self::assertEquals($this->response(), $this->store->find('user-1', 'key-1'));
    }

    public function testTheSameKeyInAnotherScopeIsASeparateEntry(): void
    {
        $this->store->save('user-1', 'key-1', $this->response('first'), 60);

        self::assertNull($this->store->find('user-2', 'key-1'));
        self::assertSame('first', $this->store->find('user-1', 'key-1')?->body);
    }

    public function testScopeAndKeyCannotBeShiftedAcrossTheSeparator(): void
    {
        $this->store->save('a', 'bc', $this->response(), 60);

        self::assertNull($this->store->find('ab', 'c'));
    }

    public function testTheEntryExpiresAfterItsTtl(): void
    {
        $this->store->save('s', 'k', $this->response(), 60);

        $this->clock->sleep(59);
        self::assertNotNull($this->store->find('s', 'k'));

        $this->clock->sleep(2);
        self::assertNull($this->store->find('s', 'k'));
    }

    public function testSavingAgainReplacesTheEntry(): void
    {
        $this->store->save('s', 'k', $this->response('old'), 60);
        $this->store->save('s', 'k', $this->response('new'), 60);

        self::assertSame('new', $this->store->find('s', 'k')?->body);
    }

    public function testDeleteRemovesTheEntry(): void
    {
        $this->store->save('s', 'k', $this->response(), 60);

        $this->store->delete('s', 'k');

        self::assertNull($this->store->find('s', 'k'));
    }

    public function testDeletingAMissingEntryIsHarmless(): void
    {
        $this->store->delete('s', 'missing');

        self::assertNull($this->store->find('s', 'missing'));
    }

    public function testAnUnreadableEntryIsTreatedAsAMissAndDropped(): void
    {
        $item = $this->pool->getItem('idempotency.'.hash('sha256', "s\0k"));
        $item->set('garbage');
        $this->pool->save($item);

        self::assertNull($this->store->find('s', 'k'));
        self::assertFalse($this->pool->hasItem($item->getKey()));
    }

    public function testCacheKeysAreSafeForAnyBackend(): void
    {
        $this->store->save('user with spaces/and{braces}', 'k:e~y', $this->response(), 60);

        self::assertNotNull($this->store->find('user with spaces/and{braces}', 'k:e~y'));
    }

    public function testAZeroTtlIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->store->save('s', 'k', $this->response(), 0);
    }

    public function testPrefixesKeepStoresApart(): void
    {
        $other = new CacheResponseStore($this->pool, 'other');
        $this->store->save('s', 'k', $this->response(), 60);

        self::assertNull($other->find('s', 'k'));
    }
}
