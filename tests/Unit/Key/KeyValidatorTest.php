<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Unit\Key;

use LazyAnts\IdempotencyBundle\Exception\InvalidKeyException;
use LazyAnts\IdempotencyBundle\Key\KeyValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class KeyValidatorTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function validKeys(): iterable
    {
        yield 'uuid v4' => ['3f2b8a1e-5c4d-4e6f-9a0b-1c2d3e4f5a6b'];
        yield 'ulid' => ['01HZX3Q8M9T5V7K2N4P6R8S0WY'];
        yield 'order number' => ['order_2026-12-16.0042'];
        yield 'namespaced' => ['checkout:cart~991'];
        yield 'single character' => ['a'];
        yield 'digits only' => ['1234567890'];
        yield 'mixed case' => ['AbCdEf'];
    }

    #[DataProvider('validKeys')]
    public function testAcceptsRealWorldKeys(string $key): void
    {
        self::assertSame($key, (new KeyValidator())->validate($key));
    }

    public function testAcceptsAKeyExactlyAtTheLimit(): void
    {
        $key = str_repeat('k', 64);

        self::assertSame($key, (new KeyValidator(64))->validate($key));
    }

    public function testRejectsAKeyOneCharacterOverTheLimit(): void
    {
        $this->expectException(InvalidKeyException::class);
        $this->expectExceptionMessage('at most 64 characters');

        (new KeyValidator(64))->validate(str_repeat('k', 65));
    }

    public function testRejectsAnEmptyKey(): void
    {
        $this->expectException(InvalidKeyException::class);
        $this->expectExceptionMessage('must not be empty');

        (new KeyValidator())->validate('');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'space' => ['abc def'];
        yield 'leading space' => [' abc'];
        yield 'trailing newline' => ["abc\n"];
        yield 'carriage return' => ["abc\r"];
        yield 'tab' => ["a\tb"];
        yield 'null byte' => ["a\0b"];
        yield 'slash' => ['a/b'];
        yield 'backslash' => ['a\\b'];
        yield 'percent' => ['a%20b'];
        yield 'quote' => ['a"b'];
        yield 'semicolon' => ['a;b'];
        yield 'comma' => ['a,b'];
        yield 'at sign' => ['a@b'];
        yield 'braces' => ['{a}'];
        yield 'unicode' => ['ключ-1'];
        yield 'emoji' => ['key-🔑'];
        yield 'html' => ['<script>'];
    }

    #[DataProvider('invalidKeys')]
    public function testRejectsCharactersOutsideTheAllowedSet(string $key): void
    {
        $this->expectException(InvalidKeyException::class);
        $this->expectExceptionMessage('may only contain');

        (new KeyValidator())->validate($key);
    }

    public function testTheLimitIsMeasuredInBytes(): void
    {
        $this->expectException(InvalidKeyException::class);

        // Two bytes per character, so 40 characters are 80 bytes and the length check fires first.
        (new KeyValidator(64))->validate(str_repeat('é', 40));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidLimits(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-5];
    }

    #[DataProvider('invalidLimits')]
    public function testRejectsAnUnusableLimit(int $limit): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new KeyValidator($limit);
    }
}
