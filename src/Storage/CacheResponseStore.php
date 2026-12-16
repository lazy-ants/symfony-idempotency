<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Storage;

use Psr\Cache\CacheItemPoolInterface;

/**
 * Stores responses in any PSR-6 pool. Keys are hashed, so neither the client key nor the scope
 * can contain characters a cache backend rejects, and one user's keys can never collide with another's.
 */
final class CacheResponseStore implements ResponseStore
{
    public function __construct(
        private readonly CacheItemPoolInterface $pool,
        private readonly string $prefix = 'idempotency',
    ) {
    }

    public function find(string $scope, string $key): ?StoredResponse
    {
        $item = $this->pool->getItem($this->cacheKey($scope, $key));
        if (!$item->isHit()) {
            return null;
        }

        $stored = StoredResponse::fromArray($item->get());
        if (null === $stored) {
            $this->pool->deleteItem($item->getKey());
        }

        return $stored;
    }

    public function save(string $scope, string $key, StoredResponse $response, int $ttl): void
    {
        if ($ttl < 1) {
            throw new \InvalidArgumentException(\sprintf('The ttl must be at least 1 second, %d given.', $ttl));
        }

        $item = $this->pool->getItem($this->cacheKey($scope, $key));
        $item->set($response->toArray());
        $item->expiresAfter($ttl);

        $this->pool->save($item);
    }

    public function delete(string $scope, string $key): void
    {
        $this->pool->deleteItem($this->cacheKey($scope, $key));
    }

    private function cacheKey(string $scope, string $key): string
    {
        return $this->prefix.'.'.hash('sha256', $scope."\0".$key);
    }
}
