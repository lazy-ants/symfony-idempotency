<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Unit\Fingerprint;

use LazyAnts\IdempotencyBundle\Fingerprint\RequestFingerprinter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class RequestFingerprinterTest extends TestCase
{
    private RequestFingerprinter $fingerprinter;

    protected function setUp(): void
    {
        $this->fingerprinter = new RequestFingerprinter();
    }

    /**
     * @param array<string, mixed>  $query
     * @param array<string, string> $server
     */
    private function request(string $method = 'POST', string $uri = '/payments', string $body = '{"amount":100}', array $query = [], array $server = []): Request
    {
        $request = Request::create($uri, $method, $query, [], [], $server + ['CONTENT_TYPE' => 'application/json'], $body);

        return $request;
    }

    public function testTheSameRequestAlwaysGivesTheSameFingerprint(): void
    {
        self::assertSame(
            $this->fingerprinter->fingerprint($this->request()),
            $this->fingerprinter->fingerprint($this->request()),
        );
    }

    public function testTheFingerprintIsASha256HexDigest(): void
    {
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $this->fingerprinter->fingerprint($this->request()));
    }

    public function testADifferentMethodChangesTheFingerprint(): void
    {
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->request('POST')),
            $this->fingerprinter->fingerprint($this->request('PATCH')),
        );
    }

    public function testTheMethodIsCaseInsensitive(): void
    {
        $lower = $this->request();
        $lower->setMethod('post');

        self::assertSame(
            $this->fingerprinter->fingerprint($this->request('POST')),
            $this->fingerprinter->fingerprint($lower),
        );
    }

    public function testADifferentPathChangesTheFingerprint(): void
    {
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->request(uri: '/payments')),
            $this->fingerprinter->fingerprint($this->request(uri: '/refunds')),
        );
    }

    public function testATrailingSlashIsADifferentPath(): void
    {
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->request(uri: '/payments')),
            $this->fingerprinter->fingerprint($this->request(uri: '/payments/')),
        );
    }

    public function testADifferentBodyChangesTheFingerprint(): void
    {
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->request(body: '{"amount":100}')),
            $this->fingerprinter->fingerprint($this->request(body: '{"amount":101}')),
        );
    }

    public function testTheBodyIsComparedByteForByte(): void
    {
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->request(body: '{"a":1,"b":2}')),
            $this->fingerprinter->fingerprint($this->request(body: '{"b":2,"a":1}')),
        );
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->request(body: '{"a":1}')),
            $this->fingerprinter->fingerprint($this->request(body: '{ "a": 1 }')),
        );
    }

    public function testAnEmptyBodyIsStable(): void
    {
        self::assertSame(
            $this->fingerprinter->fingerprint($this->request(body: '')),
            $this->fingerprinter->fingerprint($this->request(body: '')),
        );
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->request(body: '')),
            $this->fingerprinter->fingerprint($this->request(body: '0')),
        );
    }

    public function testQueryParameterOrderDoesNotMatter(): void
    {
        self::assertSame(
            $this->fingerprinter->fingerprint($this->request(uri: '/payments?a=1&b=2')),
            $this->fingerprinter->fingerprint($this->request(uri: '/payments?b=2&a=1')),
        );
    }

    public function testNestedQueryParametersAreSortedToo(): void
    {
        self::assertSame(
            $this->fingerprinter->fingerprint($this->request(uri: '/payments?filter[b]=2&filter[a]=1')),
            $this->fingerprinter->fingerprint($this->request(uri: '/payments?filter[a]=1&filter[b]=2')),
        );
    }

    public function testADifferentQueryValueChangesTheFingerprint(): void
    {
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->request(uri: '/payments?currency=EUR')),
            $this->fingerprinter->fingerprint($this->request(uri: '/payments?currency=USD')),
        );
    }

    public function testAnExtraQueryParameterChangesTheFingerprint(): void
    {
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->request(uri: '/payments')),
            $this->fingerprinter->fingerprint($this->request(uri: '/payments?dry_run=1')),
        );
    }

    public function testMediaTypeParametersAreIgnored(): void
    {
        self::assertSame(
            $this->fingerprinter->fingerprint($this->request(server: ['CONTENT_TYPE' => 'application/json'])),
            $this->fingerprinter->fingerprint($this->request(server: ['CONTENT_TYPE' => 'application/json; charset=utf-8'])),
        );
    }

    public function testTheMediaTypeIsCaseInsensitive(): void
    {
        self::assertSame(
            $this->fingerprinter->fingerprint($this->request(server: ['CONTENT_TYPE' => 'application/json'])),
            $this->fingerprinter->fingerprint($this->request(server: ['CONTENT_TYPE' => 'Application/JSON'])),
        );
    }

    public function testADifferentMediaTypeChangesTheFingerprint(): void
    {
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->request(server: ['CONTENT_TYPE' => 'application/json'])),
            $this->fingerprinter->fingerprint($this->request(server: ['CONTENT_TYPE' => 'text/plain'])),
        );
    }

    public function testUnrelatedHeadersDoNotChangeTheFingerprint(): void
    {
        self::assertSame(
            $this->fingerprinter->fingerprint($this->request()),
            $this->fingerprinter->fingerprint($this->request(server: ['HTTP_USER_AGENT' => 'other', 'HTTP_X_REQUEST_ID' => 'abc'])),
        );
    }

    public function testAFieldBoundaryCannotBeForgedByMovingTextBetweenParts(): void
    {
        // Path "/a" + body "b" must not collide with path "/" + body "ab".
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->request(uri: '/a', body: 'b')),
            $this->fingerprinter->fingerprint($this->request(uri: '/', body: 'ab')),
        );
    }
}
