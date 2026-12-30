<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Attribute;

/**
 * Finds the Idempotent attribute that applies to a controller. A method's own attribute wins over its class's,
 * so one action can opt into a longer ttl or into a required key.
 */
final class IdempotentResolver
{
    /**
     * @param class-string|null $class the class of the controller object, which is not the class that declares
     *                                 the action when the action is inherited
     */
    public function resolve(\ReflectionFunctionAbstract $controller, ?string $class = null): ?Idempotent
    {
        $onMethod = $controller->getAttributes(Idempotent::class);
        if ([] !== $onMethod) {
            return $onMethod[0]->newInstance();
        }

        $declaring = $controller instanceof \ReflectionMethod ? $controller->getDeclaringClass() : $controller->getClosureScopeClass();
        foreach ([null !== $class ? new \ReflectionClass($class) : null, $declaring] as $candidate) {
            $onClass = $candidate?->getAttributes(Idempotent::class) ?? [];
            if ([] !== $onClass) {
                return $onClass[0]->newInstance();
            }
        }

        return null;
    }
}
