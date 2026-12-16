<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Scope;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Gives every authenticated user a namespace of their own. Anonymous callers share one,
 * so an anonymous endpoint should be limited to idempotent-by-design work.
 */
final class SecurityScopeResolver implements ScopeResolver
{
    public function __construct(private readonly TokenStorageInterface $tokens)
    {
    }

    public function resolve(Request $request): string
    {
        $user = $this->tokens->getToken()?->getUser();
        if (null === $user) {
            return 'anonymous';
        }

        return 'user:'.$user->getUserIdentifier();
    }
}
