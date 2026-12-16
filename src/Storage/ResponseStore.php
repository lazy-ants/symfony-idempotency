<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Storage;

/**
 * Keeps finished responses so a retry with the same key can be answered without running the action again.
 */
interface ResponseStore
{
    public function find(string $scope, string $key): ?StoredResponse;

    /**
     * @param int $ttl seconds the response stays replayable
     */
    public function save(string $scope, string $key, StoredResponse $response, int $ttl): void;

    public function delete(string $scope, string $key): void;
}
