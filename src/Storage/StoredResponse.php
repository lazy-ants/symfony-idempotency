<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Storage;

use Symfony\Component\HttpFoundation\Response;

/**
 * The part of a response that is kept so it can be replayed, together with the fingerprint of the request it answered.
 */
final class StoredResponse
{
    public const REASON_SERVER_ERROR = 'server_error';
    public const REASON_STREAMED = 'streamed';
    public const REASON_TOO_LARGE = 'too_large';

    private const FORMAT_VERSION = 1;

    /**
     * Headers that describe one particular transfer or one particular user and are never replayed.
     */
    private const NEVER_STORED = ['set-cookie', 'set-cookie2', 'content-length', 'transfer-encoding', 'connection'];

    /**
     * @param array<string, list<string>> $headers lower-case header name => values
     */
    public function __construct(
        public readonly string $fingerprint,
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    /**
     * Returns why a response must not be stored, or null when it can be.
     */
    public static function unstorableReason(Response $response, int $maxBodyBytes): ?string
    {
        if ($response->getStatusCode() >= 500) {
            return self::REASON_SERVER_ERROR;
        }

        $content = $response->getContent();
        if (false === $content) {
            return self::REASON_STREAMED;
        }

        if (\strlen($content) > $maxBodyBytes) {
            return self::REASON_TOO_LARGE;
        }

        return null;
    }

    /**
     * @param list<string> $allowedHeaders header names (any case) that may be replayed
     */
    public static function fromResponse(string $fingerprint, Response $response, array $allowedHeaders, int $maxBodyBytes): self
    {
        $reason = self::unstorableReason($response, $maxBodyBytes);
        if (null !== $reason) {
            throw new \LogicException(\sprintf('This response cannot be stored (%s); check unstorableReason() first.', $reason));
        }

        $allowed = array_diff(array_map('strtolower', $allowedHeaders), self::NEVER_STORED);
        $headers = [];
        foreach ($response->headers->all() as $name => $values) {
            $name = strtolower($name);
            if (\in_array($name, $allowed, true)) {
                $headers[$name] = array_values(array_map('strval', $values));
            }
        }

        return new self($fingerprint, $response->getStatusCode(), $headers, (string) $response->getContent());
    }

    public function toResponse(): Response
    {
        $response = new Response($this->body, $this->status);
        foreach ($this->headers as $name => $values) {
            $response->headers->set($name, $values);
        }

        return $response;
    }

    /**
     * @return array{v: int, fingerprint: string, status: int, headers: array<string, list<string>>, body: string}
     */
    public function toArray(): array
    {
        return [
            'v' => self::FORMAT_VERSION,
            'fingerprint' => $this->fingerprint,
            'status' => $this->status,
            'headers' => $this->headers,
            'body' => $this->body,
        ];
    }

    /**
     * Returns null for anything that is not a well-formed record, so a damaged or outdated entry is treated as a miss.
     */
    public static function fromArray(mixed $data): ?self
    {
        if (!\is_array($data)
            || self::FORMAT_VERSION !== ($data['v'] ?? null)
            || !\is_string($data['fingerprint'] ?? null)
            || !\is_int($data['status'] ?? null)
            || $data['status'] < 100 || $data['status'] > 599
            || !\is_string($data['body'] ?? null)
            || !\is_array($data['headers'] ?? null)
        ) {
            return null;
        }

        $headers = [];
        foreach ($data['headers'] as $name => $values) {
            if (!\is_string($name) || !\is_array($values) || !array_is_list($values)) {
                return null;
            }
            foreach ($values as $value) {
                if (!\is_string($value)) {
                    return null;
                }
            }
            $headers[$name] = $values;
        }

        return new self($data['fingerprint'], $data['status'], $headers, $data['body']);
    }
}
