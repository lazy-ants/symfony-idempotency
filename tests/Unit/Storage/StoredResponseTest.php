<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Unit\Storage;

use LazyAnts\IdempotencyBundle\Storage\StoredResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StoredResponseTest extends TestCase
{
    private const ALLOWED = ['Content-Type', 'Location'];

    public function testKeepsStatusBodyAndFingerprint(): void
    {
        $stored = StoredResponse::fromResponse('fp', new Response('hello', 201), self::ALLOWED, 1024);

        self::assertSame('fp', $stored->fingerprint);
        self::assertSame(201, $stored->status);
        self::assertSame('hello', $stored->body);
    }

    public function testKeepsOnlyAllowedHeaders(): void
    {
        $response = new Response('x', 201, ['Location' => '/payments/1', 'X-Secret' => 'hidden', 'Content-Type' => 'text/plain']);

        $stored = StoredResponse::fromResponse('fp', $response, self::ALLOWED, 1024);

        self::assertSame(['location' => ['/payments/1'], 'content-type' => ['text/plain']], $stored->headers);
    }

    public function testTheAllowListIsCaseInsensitive(): void
    {
        $response = new Response('x', 200, ['LOCATION' => '/a']);

        $stored = StoredResponse::fromResponse('fp', $response, ['location'], 1024);

        self::assertSame(['location' => ['/a']], $stored->headers);
    }

    public function testKeepsEveryValueOfAMultiValueHeader(): void
    {
        $response = new Response('x', 200);
        $response->headers->set('Link', ['</a>; rel=next', '</b>; rel=prev'], true);

        $stored = StoredResponse::fromResponse('fp', $response, ['link'], 1024);

        self::assertSame(['</a>; rel=next', '</b>; rel=prev'], $stored->headers['link']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function neverStoredHeaders(): iterable
    {
        yield 'set-cookie' => ['Set-Cookie'];
        yield 'content-length' => ['Content-Length'];
        yield 'transfer-encoding' => ['Transfer-Encoding'];
        yield 'connection' => ['Connection'];
    }

    #[DataProvider('neverStoredHeaders')]
    public function testSomeHeadersAreNeverStoredEvenWhenAllowListed(string $name): void
    {
        $response = new Response('x', 200);
        $response->headers->set($name, 'value');

        $stored = StoredResponse::fromResponse('fp', $response, [$name], 1024);

        self::assertArrayNotHasKey(strtolower($name), $stored->headers);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function storableStatuses(): iterable
    {
        foreach ([200, 201, 202, 204, 301, 302, 304, 400, 401, 403, 404, 409, 422, 429, 499] as $status) {
            yield (string) $status => [$status];
        }
    }

    #[DataProvider('storableStatuses')]
    public function testSuccessRedirectAndClientErrorResponsesAreStorable(int $status): void
    {
        self::assertNull(StoredResponse::unstorableReason(new Response('', $status), 1024));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function serverErrors(): iterable
    {
        foreach ([500, 501, 502, 503, 504, 599] as $status) {
            yield (string) $status => [$status];
        }
    }

    #[DataProvider('serverErrors')]
    public function testServerErrorsAreNotStorable(int $status): void
    {
        self::assertSame(StoredResponse::REASON_SERVER_ERROR, StoredResponse::unstorableReason(new Response('', $status), 1024));
    }

    public function testStreamedResponsesAreNotStorable(): void
    {
        $response = new StreamedResponse(static function (): void {
            echo 'chunk';
        });

        self::assertSame(StoredResponse::REASON_STREAMED, StoredResponse::unstorableReason($response, 1024));
    }

    public function testFileResponsesAreNotStorable(): void
    {
        self::assertSame(StoredResponse::REASON_STREAMED, StoredResponse::unstorableReason(new BinaryFileResponse(__FILE__), 1024));
    }

    public function testABodyExactlyAtTheLimitIsStorable(): void
    {
        self::assertNull(StoredResponse::unstorableReason(new Response(str_repeat('a', 100)), 100));
    }

    public function testABodyOneByteOverTheLimitIsNotStorable(): void
    {
        self::assertSame(StoredResponse::REASON_TOO_LARGE, StoredResponse::unstorableReason(new Response(str_repeat('a', 101)), 100));
    }

    public function testAnEmptyBodyIsStorable(): void
    {
        self::assertNull(StoredResponse::unstorableReason(new Response('', 204), 0));
    }

    public function testTheServerErrorReasonWinsOverTheSizeReason(): void
    {
        self::assertSame(StoredResponse::REASON_SERVER_ERROR, StoredResponse::unstorableReason(new Response(str_repeat('a', 500), 500), 10));
    }

    public function testBuildingFromAnUnstorableResponseIsAProgrammingError(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('server_error');

        StoredResponse::fromResponse('fp', new Response('', 500), self::ALLOWED, 1024);
    }

    public function testRebuildsAnEquivalentResponse(): void
    {
        $original = new JsonResponse(['id' => 7], 201, ['Location' => '/payments/7']);

        $replayed = StoredResponse::fromResponse('fp', $original, self::ALLOWED, 1024)->toResponse();

        self::assertSame(201, $replayed->getStatusCode());
        self::assertSame('{"id":7}', $replayed->getContent());
        self::assertSame('/payments/7', $replayed->headers->get('Location'));
        self::assertStringStartsWith('application/json', (string) $replayed->headers->get('Content-Type'));
    }

    public function testRoundTripsThroughAnArray(): void
    {
        $stored = new StoredResponse('fp', 201, ['location' => ['/a'], 'link' => ['x', 'y']], "bin\0ary\xff");

        $restored = StoredResponse::fromArray($stored->toArray());

        self::assertEquals($stored, $restored);
    }

    public function testRoundTripsThroughSerialisation(): void
    {
        $stored = new StoredResponse('fp', 200, [], 'body');

        $restored = StoredResponse::fromArray(unserialize(serialize($stored->toArray())));

        self::assertEquals($stored, $restored);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function malformedRecords(): iterable
    {
        $valid = ['v' => 1, 'fingerprint' => 'fp', 'status' => 200, 'headers' => [], 'body' => ''];

        yield 'not an array' => ['string'];
        yield 'null' => [null];
        yield 'empty array' => [[]];
        yield 'unknown version' => [['v' => 2] + $valid];
        yield 'missing version' => [array_diff_key($valid, ['v' => 1])];
        yield 'fingerprint not a string' => [['fingerprint' => 5] + $valid];
        yield 'status not an int' => [['status' => '200'] + $valid];
        yield 'status below range' => [['status' => 99] + $valid];
        yield 'status above range' => [['status' => 600] + $valid];
        yield 'body not a string' => [['body' => ['x']] + $valid];
        yield 'headers not an array' => [['headers' => 'x'] + $valid];
        yield 'header name not a string' => [['headers' => [0 => ['a']]] + $valid];
        yield 'header values not an array' => [['headers' => ['location' => 'a']] + $valid];
        yield 'header values not a list' => [['headers' => ['location' => ['k' => 'a']]] + $valid];
        yield 'header value not a string' => [['headers' => ['location' => [1]]] + $valid];
    }

    #[DataProvider('malformedRecords')]
    public function testAMalformedRecordIsRejected(mixed $record): void
    {
        self::assertNull(StoredResponse::fromArray($record));
    }

    public function testAMinimalValidRecordIsAccepted(): void
    {
        $record = StoredResponse::fromArray(['v' => 1, 'fingerprint' => 'fp', 'status' => 204, 'headers' => [], 'body' => '']);

        self::assertNotNull($record);
        self::assertSame(204, $record->status);
    }
}
