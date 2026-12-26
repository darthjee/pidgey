# Idempotency, errors and limits

- Idempotency: which key is sent, `idempotency_key` (1 to 255 visible ASCII), replayed answers. The Django backend accepts no caller key, so resending a message there can deliver it again.
- Errors: every `PidgeyError` attribute, client-local codes, redirects, `possibly_sent`, retry rules and backoff, `KeyboardInterrupt` and other non-`Exception` errors.
- Limits and compatibility: versioning (as the package's rules state), server compatibility, supported Python and Django versions, forward compatibility, zero runtime dependencies.

## Files to Change
- `docs/guides/pidgey-python/idempotency.md` — new
- `docs/guides/pidgey-python/errors.md` — new
- `docs/guides/pidgey-python/limits-and-compatibility.md` — new
