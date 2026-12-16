<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Unit\Attribute;

use LazyAnts\IdempotencyBundle\Attribute\Idempotent;
use LazyAnts\IdempotencyBundle\Attribute\IdempotentResolver;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\ClassLevelClosureFactory;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\ClassLevelController;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\InvokableController;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\MethodLevelController;
use LazyAnts\IdempotencyBundle\Tests\Fixtures\PlainController;
use PHPUnit\Framework\TestCase;

final class IdempotentResolverTest extends TestCase
{
    private IdempotentResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new IdempotentResolver();
    }

    public function testAControllerWithoutTheAttributeIsNotIdempotent(): void
    {
        self::assertNull($this->resolver->resolve(new \ReflectionMethod(PlainController::class, 'action')));
    }

    public function testAMethodAttributeApplies(): void
    {
        $found = $this->resolver->resolve(new \ReflectionMethod(MethodLevelController::class, 'action'));

        self::assertInstanceOf(Idempotent::class, $found);
        self::assertTrue($found->required);
    }

    public function testAnotherMethodOfTheSameClassIsNotAffected(): void
    {
        self::assertNull($this->resolver->resolve(new \ReflectionMethod(MethodLevelController::class, 'other')));
    }

    public function testAClassAttributeAppliesToEveryMethod(): void
    {
        $found = $this->resolver->resolve(new \ReflectionMethod(ClassLevelController::class, 'action'));

        self::assertSame(100, $found?->ttl);
    }

    public function testTheMethodAttributeWinsOverTheClassAttribute(): void
    {
        $found = $this->resolver->resolve(new \ReflectionMethod(ClassLevelController::class, 'overridden'));

        self::assertSame(200, $found?->ttl);
        self::assertTrue($found->required);
    }

    public function testAnInvokableControllerUsesItsClassAttribute(): void
    {
        $found = $this->resolver->resolve(new \ReflectionMethod(InvokableController::class, '__invoke'));

        self::assertSame(300, $found?->ttl);
    }

    public function testAClosureWithoutAScopeIsNotIdempotent(): void
    {
        self::assertNull($this->resolver->resolve(new \ReflectionFunction(static fn () => null)));
    }

    public function testAClosureDefinedInsideAnAnnotatedClassInheritsTheClassAttribute(): void
    {
        $closure = (new ClassLevelClosureFactory())->make();

        self::assertSame(400, $this->resolver->resolve(new \ReflectionFunction($closure))?->ttl);
    }
}
