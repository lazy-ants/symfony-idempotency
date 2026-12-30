<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Fingerprint;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reduces a request to a hash, so a replayed key can be checked against what it was first used for.
 *
 * The body is hashed byte for byte: two JSON documents that mean the same but are formatted differently
 * are different requests. The query string is normalised, so parameter order does not matter.
 *
 * PHP parses a multipart body itself and leaves nothing to read, so for those requests the form fields
 * and the uploaded files are hashed instead.
 */
final class RequestFingerprinter
{
    public function fingerprint(Request $request): string
    {
        $mediaType = $this->mediaType($request);
        $content = $request->getContent();

        $parts = [
            strtoupper($request->getMethod()),
            $request->getPathInfo(),
            $this->normaliseQuery($request->query->all()),
            $mediaType,
            hash('sha256', $content),
        ];
        if ('' === $content && 'multipart/form-data' === $mediaType) {
            $parts[] = $this->hashForm($request);
        }

        return hash('sha256', implode("\n", $parts));
    }

    private function hashForm(Request $request): string
    {
        $fields = $request->request->all();
        $this->sortRecursively($fields);

        $files = $this->describeFiles($request->files->all());
        $this->sortRecursively($files);

        return hash('sha256', serialize([$fields, $files]));
    }

    /**
     * Replaces every upload with what the client sent, leaving out the temporary path that differs on each request.
     *
     * @param array<array-key, mixed> $files
     *
     * @return array<array-key, mixed>
     */
    private function describeFiles(array $files): array
    {
        return array_map(fn (mixed $file): mixed => match (true) {
            \is_array($file) => $this->describeFiles($file),
            $file instanceof UploadedFile => [
                'name' => $file->getClientOriginalName(),
                'type' => $file->getClientMimeType(),
                'error' => $file->getError(),
                'hash' => \UPLOAD_ERR_OK === $file->getError() ? hash_file('sha256', $file->getPathname()) : null,
            ],
            default => null,
        }, $files);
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
