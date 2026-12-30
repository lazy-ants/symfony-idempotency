# symfony-idempotency

[![CI](https://github.com/lazy-ants/symfony-idempotency/actions/workflows/ci.yml/badge.svg)](https://github.com/lazy-ants/symfony-idempotency/actions/workflows/ci.yml)

A Symfony bundle that makes `POST` and `PATCH` requests safely retryable. A client sends an `Idempotency-Key` header, and the action runs once, however many times the request arrives: network retries, double clicks and impatient webhooks get the stored response instead of a second charge, order or email.

```php
use LazyAnts\IdempotencyBundle\Attribute\Idempotent;

final class PaymentController
{
    #[Route('/payments', methods: ['POST'])]
    #[Idempotent(ttl: 3600, required: true)]
    public function create(Request $request): JsonResponse
    {
        // Runs once per key, even when the client retries.
    }
}
```

## Requirements

- PHP 8.2 or newer
- Symfony 7.4 or 8.x (`http-kernel`, `cache`, `lock`)
- `symfony/security-bundle` is optional and scopes keys per user

## Install

The package is not on Packagist yet, so add the repository first:

```bash
composer config repositories.lazy-ants-idempotency vcs https://github.com/lazy-ants/symfony-idempotency
composer require lazy-ants/symfony-idempotency:^0.1
```

Enable the bundle if Flex did not:

```php
// config/bundles.php
return [
    LazyAnts\IdempotencyBundle\LazyAntsIdempotencyBundle::class => ['all' => true],
];
```

The bundle needs a lock factory. If your application has none yet:

```yaml
# config/packages/framework.yaml
framework:
    lock: '%env(LOCK_DSN)%' # e.g. redis://localhost, or "flock" for a single server
```

Use a lock and a cache that every worker shares (Redis, a database, a shared volume). With a per-process cache, a retry that lands on another worker runs the action again.

## How it behaves

| The request | The response |
| --- | --- |
| First request with a key | The action runs. A response that is safe to replay is stored. |
| Retry after it finished | The stored response, with `Idempotency-Replayed: true`. The action does not run. |
| Retry while the first is still running | `409 Conflict` with `Retry-After: 1`. |
| Same key, different method, path, query or body | `422 Unprocessable Entity`. |
| Malformed `Idempotency-Key` | `400 Bad Request`. |
| No key, and `required: true` | `400 Bad Request`. |
| No key, and `required: false` (default) | The action runs as if the bundle were not there. |

Rejections are `application/problem+json`.

What is stored, and what is not:

- Stored: any response below `500`, including `4xx`. A client that sent an invalid payload gets the same answer on retry.
- Not stored: `5xx` responses, streamed and file responses, and bodies over `max_body_bytes`. After one of these the key is free again, so the client can retry and reach the action.
- An exception releases the key.
- Only the headers in `replayed_headers` are replayed. `Set-Cookie` is never stored, whatever the configuration says.

## Whose keys are they

Two users who pick the same key must not see each other's responses. By default every authenticated user has a namespace of their own, and everybody who is not authenticated shares one. A mismatch on another user's key looks the same as a key that was never used.

```yaml
# config/packages/lazy_ants_idempotency.yaml
lazy_ants_idempotency:
    scope: security   # security (default) | global | custom
```

For tenants, API clients or anything else, implement `ScopeResolver` and point the bundle at it:

```yaml
lazy_ants_idempotency:
    scope: custom
    scope_resolver: App\Idempotency\TenantScopeResolver
```

A resolver returns one string per request. Keep it cheap and never return something the caller can choose freely when the scope is meant to keep callers apart:

```php
final class TenantScopeResolver implements ScopeResolver
{
    public function __construct(private readonly TenantContext $tenants)
    {
    }

    public function resolve(Request $request): string
    {
        return 'tenant:'.$this->tenants->current()->id();
    }
}
```

Users of one tenant then share keys, and tenants never see each other's. The tests exercise this with a resolver that reads a header, which is fine for a test and not for production.

## Configuration

```yaml
lazy_ants_idempotency:
    ttl: 86400               # seconds a response stays replayable
    lock_ttl: 30             # keep this above your slowest endpoint
    max_key_length: 255
    max_body_bytes: 1048576  # larger responses are not stored
    replayed_headers: [Content-Type, Location, Content-Language, Link]
    cache_pool: cache.app    # any PSR-6 pool service
    lock_factory: lock.factory
    scope: security
```

`#[Idempotent]` takes `ttl` (overrides the default for one action) and `required`. Put it on a method, or on the class to cover every action in it, inherited ones included; a method's attribute wins. Only `POST` and `PATCH` are intercepted. Other methods are idempotent by definition.

## Keys

A key is 1 to `max_key_length` characters from `A-Z a-z 0-9 . _ : ~ -`. UUIDs, ULIDs and order numbers fit. Anything that could be abused in a cache key or a log line is rejected before it gets near either.

The request is fingerprinted from its method, path, sorted query string, media type and the exact bytes of its body. For `multipart/form-data`, which PHP parses before anyone can read the bytes, the form fields and the name, type and content of every uploaded file are compared instead. Two JSON documents that mean the same thing but are formatted differently are different requests.

## Limits worth knowing

- The lock is held for the whole request. If a request outlives `lock_ttl`, a retry can start a second run. Set `lock_ttl` above your slowest endpoint, and make the action itself safe against a duplicate where money is involved.
- A crash after the action's side effects but before the response is stored leaves nothing to replay. The key is free again, so the retry runs the action a second time. This is inherent to any scheme that does not share a transaction with the action.
- Responses are stored as they are. Do not put secrets in a response you would not want sitting in the cache for `ttl` seconds.

## Development

```bash
composer install
composer check   # style, PHPStan at max level, PHPUnit
```

The tests include a complete Symfony application (`tests/Fixtures/TestKernel.php`) that boots the bundle with FrameworkBundle and SecurityBundle, so wiring and configuration are exercised for real.

## License

MIT © Lazy Ants
