<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Guard;

use LazyAnts\IdempotencyBundle\Storage\ResponseStore;
use LazyAnts\IdempotencyBundle\Storage\StoredResponse;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\LockFactory;

/**
 * Decides whether a request with an Idempotency-Key runs, is answered from the store, or is turned away.
 *
 * The first request with a key takes a lock for its whole lifetime. A retry that arrives meanwhile gets 409,
 * a retry that arrives afterwards gets the stored response, and a retry whose payload differs gets 422.
 */
final class IdempotencyGuard
{
    public const REPLAY_HEADER = 'Idempotency-Replayed';

    /**
     * @param list<string> $replayedHeaders response headers that are kept and replayed
     */
    public function __construct(
        private readonly ResponseStore $store,
        private readonly LockFactory $locks,
        private readonly int $lockTtl = 30,
        private readonly array $replayedHeaders = ['Content-Type', 'Location', 'Content-Language', 'Link'],
        private readonly int $maxBodyBytes = 1048576,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function begin(string $scope, string $key, string $fingerprint): Attempt
    {
        $early = $this->lookup($scope, $key, $fingerprint);
        if (null !== $early) {
            return $early;
        }

        $lock = $this->locks->createLock('idempotency.'.hash('sha256', $scope."\0".$key), (float) $this->lockTtl, false);
        if (!$lock->acquire(false)) {
            $this->logger->info('Idempotency key is in use by a request that has not finished.', ['scope_hash' => hash('sha256', $scope)]);

            return Attempt::reject(self::problem(409, 'A request with this Idempotency-Key is still being processed.', ['Retry-After' => '1']));
        }

        // Another worker may have finished between the first lookup and taking the lock.
        $late = $this->lookup($scope, $key, $fingerprint);
        if (null !== $late) {
            $lock->release();

            return $late;
        }

        return Attempt::proceed($lock);
    }

    /**
     * Stores the response when it is safe to replay, then releases the lock either way.
     */
    public function complete(string $scope, string $key, string $fingerprint, Attempt $attempt, Response $response, int $ttl): void
    {
        try {
            $reason = StoredResponse::unstorableReason($response, $this->maxBodyBytes);
            if (null === $reason) {
                $this->store->save($scope, $key, StoredResponse::fromResponse($fingerprint, $response, $this->replayedHeaders, $this->maxBodyBytes), $ttl);
            } else {
                $this->logger->info('Response was not stored for replay.', ['reason' => $reason]);
            }
        } finally {
            $this->release($attempt);
        }
    }

    /**
     * Releases the lock without storing anything, so the client may retry.
     */
    public function abandon(Attempt $attempt): void
    {
        $this->release($attempt);
    }

    private function lookup(string $scope, string $key, string $fingerprint): ?Attempt
    {
        $stored = $this->store->find($scope, $key);
        if (null === $stored) {
            return null;
        }

        if (!hash_equals($stored->fingerprint, $fingerprint)) {
            return Attempt::reject(self::problem(422, 'This Idempotency-Key was already used with a different request.'));
        }

        $response = $stored->toResponse();
        $response->headers->set(self::REPLAY_HEADER, 'true');

        return Attempt::replay($response);
    }

    private function release(Attempt $attempt): void
    {
        $attempt->lock?->release();
    }

    /**
     * @param array<string, string> $headers
     */
    private static function problem(int $status, string $detail, array $headers = []): JsonResponse
    {
        $response = new JsonResponse(['status' => $status, 'title' => Response::$statusTexts[$status] ?? 'Error', 'detail' => $detail], $status, $headers);
        $response->headers->set('Content-Type', 'application/problem+json');

        return $response;
    }
}
