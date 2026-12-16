# Contributing

Thanks for helping. The bundle is small on purpose: it should stay easy to audit and well tested, because it decides whether a payment runs twice.

## Setup

```
git clone https://github.com/lazy-ants/symfony-idempotency
cd symfony-idempotency
composer install
composer check
```

`composer check` runs PHP-CS-Fixer in dry-run mode, PHPStan at its maximum level and PHPUnit. PHP 8.2 or newer is required. Adding a runtime dependency needs a strong reason.

## Tests

- `tests/Unit` covers single classes. `tests/Functional` boots a complete Symfony application (`tests/Fixtures/TestKernel.php`) and sends requests through it.
- Tests must be deterministic: inject a clock, do not sleep, and do not contact the network.
- A bug fix comes with a test that fails without it.
- A behaviour that depends on the cache, the lock or the firewall needs a functional test as well, because a unit test with a fake cannot show that the wiring works.

## Style

- Small commits with a conventional prefix: `feat`, `fix`, `test`, `docs`, `ci`, `chore`.
- `composer cs:fix` formats the code. PHPStan stays at `max` without a baseline.
- Behaviour a client can observe (status codes, headers, what is stored) is documented in the README. Change both together.
- Never put a key, a request body or a stored response into a log message or an exception message.

## Reporting problems

Open an issue with the request you sent (secrets removed), the response you got and what you expected. For a security problem, see [SECURITY.md](SECURITY.md) instead.
