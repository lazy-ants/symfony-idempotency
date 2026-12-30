<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Unit\Fingerprint;

use LazyAnts\IdempotencyBundle\Fingerprint\RequestFingerprinter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

final class RequestFingerprinterTest extends TestCase
{
    private RequestFingerprinter $fingerprinter;

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        $this->fingerprinter = new RequestFingerprinter();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            unlink($path);
        }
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

    public function testADifferentFormFieldChangesTheFingerprintOfAMultipartRequest(): void
    {
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->multipart(['amount' => '100'])),
            $this->fingerprinter->fingerprint($this->multipart(['amount' => '999'])),
        );
    }

    public function testAnotherFileContentChangesTheFingerprint(): void
    {
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->multipart(files: ['invoice' => $this->upload('one')])),
            $this->fingerprinter->fingerprint($this->multipart(files: ['invoice' => $this->upload('two')])),
        );
    }

    public function testAnotherFileNameChangesTheFingerprint(): void
    {
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->multipart(files: ['invoice' => $this->upload('one', 'a.pdf')])),
            $this->fingerprinter->fingerprint($this->multipart(files: ['invoice' => $this->upload('one', 'b.pdf')])),
        );
    }

    public function testNestedFilesAreCompared(): void
    {
        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->multipart(files: ['pages' => [$this->upload('1'), $this->upload('2')]])),
            $this->fingerprinter->fingerprint($this->multipart(files: ['pages' => [$this->upload('1'), $this->upload('3')]])),
        );
    }

    public function testARetriedUploadHasTheSameFingerprint(): void
    {
        // A client that sends the form again picks a new boundary, and PHP stores the file under a new temporary name.
        self::assertSame(
            $this->fingerprinter->fingerprint($this->multipart(['a' => '1', 'b' => ['x' => '2']], ['invoice' => $this->upload('one')], 'first')),
            $this->fingerprinter->fingerprint($this->multipart(['b' => ['x' => '2'], 'a' => '1'], ['invoice' => $this->upload('one')], 'second')),
        );
    }

    public function testAFailedUploadCanBeFingerprinted(): void
    {
        $failed = new UploadedFile('', 'big.pdf', 'application/pdf', \UPLOAD_ERR_INI_SIZE, true);

        self::assertNotSame(
            $this->fingerprinter->fingerprint($this->multipart(files: ['invoice' => $failed])),
            $this->fingerprinter->fingerprint($this->multipart(files: ['invoice' => $this->upload('one', 'big.pdf')])),
        );
    }

    /**
     * PHP parses a multipart body itself and leaves php://input empty, so these requests have no content.
     *
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $files
     */
    private function multipart(array $fields = [], array $files = [], string $boundary = 'b'): Request
    {
        return Request::create('/payments', 'POST', $fields, [], $files, ['CONTENT_TYPE' => 'multipart/form-data; boundary='.$boundary], '');
    }

    private function upload(string $content, string $name = 'invoice.pdf'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'fingerprint');
        self::assertIsString($path);
        $this->temporaryFiles[] = $path;
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }
}
