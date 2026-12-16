# Security policy

## Supported versions

The latest release receives security fixes.

## Reporting a vulnerability

Please do not open a public issue. Use GitHub's private vulnerability reporting: open the **Security** tab of this repository and choose **Report a vulnerability**.

Include the version, the request you sent and what happened. You can expect an acknowledgement within a few working days.

## What counts

This bundle stands in front of actions that move money and stock, so these are security relevant:

- **Cross-user leaks.** Any way for one caller to receive, trigger or detect another caller's stored response or key, including through the scope, the cache key or the mismatch response.
- **Double execution.** A way to make an action run twice for one key while the first run is still holding it, other than a request outliving `lock_ttl`.
- **Bypasses.** A request that should be intercepted but is not: another HTTP method spelling, a sub-request, a controller reached through a different route.
- **Injection through the key.** A key that reaches a cache backend, a log line or a header in a form that changes their meaning.
- **Replay of what must not be replayed.** Cookies, credentials or `5xx` errors in a stored response.
- **Resource limits.** Ways around `max_key_length` or `max_body_bytes`.

## Out of scope

- Actions that are unsafe to retry after a crash between their side effects and the stored response. The README describes this limit.
- A `lock_ttl` set below the slowest endpoint.
- Anything that needs control of the cache or lock backend.
