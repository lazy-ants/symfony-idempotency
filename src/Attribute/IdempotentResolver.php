<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Attribute;

/**
 * Finds the Idempotent attribute that applies to a controller. A method's own attribute wins over its class's,
 * so one action can opt into a longer ttl or into a required key.
 */
final class IdempotentResolver
{
    public function resolve(\ReflectionFunctionAbstract $controller): ?Idempotent
    {
        $onMethod = $controller->getAttributes(Idempotent::class);
        if ([] !== $onMethod) {
            return $onMethod[0]->newInstance();
        }

        $class = $controller instanceof \ReflectionMethod ? $controller->getDeclaringClass() : $controller->getClosureScopeClass();
        $onClass = $class?->getAttributes(Idempotent::class) ?? [];

        return [] !== $onClass ? $onClass[0]->newInstance() : null;
    }
}
