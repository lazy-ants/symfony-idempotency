<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Fingerprint;

use Symfony\Component\HttpFoundation\Request;

/**
 * Reduces a request to a hash, so a replayed key can be checked against what it was first used for.
 *
 * The body is hashed byte for byte: two JSON documents that mean the same but are formatted differently
 * are different requests. The query string is normalised, so parameter order does not matter.
 */
final class RequestFingerprinter
{
    public function fingerprint(Request $request): string
    {
        return hash('sha256', implode("\n", [
            strtoupper($request->getMethod()),
            $request->getPathInfo(),
            $this->normaliseQuery($request->query->all()),
            $this->mediaType($request),
            hash('sha256', $request->getContent()),
        ]));
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function normaliseQuery(array $query): string
    {
        $this->sortRecursively($query);

        return http_build_query($query, '', '&', \PHP_QUERY_RFC3986);
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private function sortRecursively(array &$values): void
    {
        ksort($values);

        foreach ($values as &$value) {
            if (\is_array($value)) {
                $this->sortRecursively($value);
            }
        }
    }

    private function mediaType(Request $request): string
    {
        $contentType = (string) $request->headers->get('Content-Type', '');

        return strtolower(trim(explode(';', $contentType, 2)[0]));
    }
}
