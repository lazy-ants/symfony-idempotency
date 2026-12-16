<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Unit\Attribute;

use LazyAnts\IdempotencyBundle\Attribute\Idempotent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IdempotentTest extends TestCase
{
    public function testDefaultsAreOptionalAndUseTheConfiguredTtl(): void
    {
        $attribute = new Idempotent();

        self::assertNull($attribute->ttl);
        self::assertFalse($attribute->required);
    }

    public function testCarriesTheGivenValues(): void
    {
        $attribute = new Idempotent(ttl: 600, required: true);

        self::assertSame(600, $attribute->ttl);
        self::assertTrue($attribute->required);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidTtls(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'large negative' => [-86400];
    }

    #[DataProvider('invalidTtls')]
    public function testRejectsATtlBelowOneSecond(int $ttl): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('at least 1 second');

        new Idempotent(ttl: $ttl);
    }

    public function testTheAttributeTargetsClassesAndMethods(): void
    {
        $reflection = new \ReflectionClass(Idempotent::class);
        $attributes = $reflection->getAttributes(\Attribute::class);

        self::assertCount(1, $attributes);
        self::assertSame(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD, $attributes[0]->getArguments()[0]);
    }

    public function testTheAttributeCanBeReadFromAnAnnotatedMethod(): void
    {
        $method = new \ReflectionMethod(new class {
            #[Idempotent(ttl: 30)]
            public function action(): void
            {
            }
        }, 'action');

        $instances = $method->getAttributes(Idempotent::class);

        self::assertCount(1, $instances);
        self::assertSame(30, $instances[0]->newInstance()->ttl);
    }
}
