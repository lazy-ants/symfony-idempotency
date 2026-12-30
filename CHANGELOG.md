# Changelog

## 0.1.1

- Fixed: a `multipart/form-data` request with other fields or other files got the stored response of the first one instead of `422`. PHP leaves the body of such a request empty, so all of them had the same fingerprint. Upload requests stored by 0.1.0 are answered with `422` when they are retried after the update.
- Fixed: `#[Idempotent]` on a class did nothing for actions the class inherits, so they ran on every retry, and `required: true` was not enforced.
- Fixed: when an action forwarded a copy of its request to another controller, the end of that sub-request released the key and stored the inner response, so a retry could run the action again or get the wrong answer.

## 0.1.0

First release.

- `#[Idempotent]` attribute for controller methods and classes, with `ttl` and `required`.
- `Idempotency-Key` handling for `POST` and `PATCH`: first request runs, a retry after it gets the stored response, a retry during it gets `409`, a reused key with a different request gets `422`.
- Request fingerprint from method, path, sorted query, media type and body bytes.
- Responses stored in any PSR-6 pool; `5xx`, streamed, file and oversized responses are not stored.
- Per-key locking with Symfony Lock, released on completion, on exception and when the request object is destroyed.
- Key scopes: `security` (per user), `global`, or a custom `ScopeResolver`.
- PHP 8.2 to 8.5, Symfony 7.4 and 8.x.
