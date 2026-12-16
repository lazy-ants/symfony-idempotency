<?php

declare(strict_types=1);

namespace LazyAnts\IdempotencyBundle\Tests\Unit\Scope;

use LazyAnts\IdempotencyBundle\Scope\GlobalScopeResolver;
use LazyAnts\IdempotencyBundle\Scope\SecurityScopeResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class ScopeResolverTest extends TestCase
{
    public function testTheGlobalResolverIgnoresTheRequest(): void
    {
        $resolver = new GlobalScopeResolver();

        self::assertSame('global', $resolver->resolve(Request::create('/a')));
        self::assertSame('global', $resolver->resolve(Request::create('/b', 'POST')));
    }

    public function testAnAnonymousCallerHasTheAnonymousScope(): void
    {
        $resolver = new SecurityScopeResolver(new TokenStorage());

        self::assertSame('anonymous', $resolver->resolve(Request::create('/')));
    }

    public function testAnAuthenticatedUserHasAScopeOfTheirOwn(): void
    {
        $tokens = new TokenStorage();
        $user = new InMemoryUser('alice', null, ['ROLE_USER']);
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        self::assertSame('user:alice', (new SecurityScopeResolver($tokens))->resolve(Request::create('/')));
    }

    public function testDifferentUsersGetDifferentScopes(): void
    {
        $tokens = new TokenStorage();
        $resolver = new SecurityScopeResolver($tokens);

        $alice = new InMemoryUser('alice', null);
        $tokens->setToken(new UsernamePasswordToken($alice, 'main', []));
        $first = $resolver->resolve(Request::create('/'));

        $bob = new InMemoryUser('bob', null);
        $tokens->setToken(new UsernamePasswordToken($bob, 'main', []));
        $second = $resolver->resolve(Request::create('/'));

        self::assertNotSame($first, $second);
    }

    public function testALoggedOutUserFallsBackToAnonymous(): void
    {
        $tokens = new TokenStorage();
        $user = new InMemoryUser('alice', null);
        $tokens->setToken(new UsernamePasswordToken($user, 'main', []));
        $resolver = new SecurityScopeResolver($tokens);
        $tokens->setToken(null);

        self::assertSame('anonymous', $resolver->resolve(Request::create('/')));
    }
}
