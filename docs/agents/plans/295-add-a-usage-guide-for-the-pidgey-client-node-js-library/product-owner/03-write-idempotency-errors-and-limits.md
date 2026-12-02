# Write idempotency, errors and limits

`docs/guides/pidgey-nodejs/idempotency.md`:

- Every call sends a key: the caller's `idempotencyKey`, or a `crypto.randomUUID()` generated once per `send`.
- A caller key must be 1–255 characters in `0x21`–`0x7E`.
- Every attempt of one call reuses the same key and body.
- `replayed: true` means "a stored answer was replayed, nothing was sent by this call".
- A Pidgey that predates the header ignores it, so a retry may deliver twice; link to `./limits-and-compatibility.md`.
- TTL, per-organization scope and the `422`/`409` codes are a link to `../pidgey-api/idempotency.md`.

`docs/guides/pidgey-nodejs/errors.md`:

- `PidgeyError` has six enumerable fields: `code`, `message`, `statusCode`, `details`, `smtp`, `possiblySent`. Say what each carries; the optional ones are present only when set.
- The non-enumerable `body` and `bodyTruncated`:
  - they are left out of `JSON.stringify`, so reading them is a deliberate act;
  - `body` arrives redacted and cut to 4 KiB;
  - show the `JSON.stringify(error)` proof once.
- Four client-local codes: `CLIENT_CONFIGURATION`, `NETWORK_ERROR`, `INVALID_RESPONSE`, `ABORTED`. More may be added, so a handler must not treat them as a closed set.
- A 3xx is never followed and rejects with `INVALID_RESPONSE`, keeping `statusCode`. The reason: a redirect would send the token to another host.
- `possiblySent` meaning.
- Retry behaviour by category and option, **with no per-code table**:
  - transient failures are retried by default, up to `maxRetries`;
  - ambiguous failures are retried only with `retryAmbiguous: true` (accepting the duplicate risk);
  - everything else is never retried;
  - backoff is `retryDelayMs` doubling, capped at 8000 ms.
  - Link `../pidgey-api/building-a-client.md` as the normative per-code statement.
- The token-safety point (logging the client is safe) is stated once here, briefly.

`docs/guides/pidgey-nodejs/limits-and-compatibility.md`:

- `0.x` versioning: a breaking change bumps the minor. List what counts as breaking and what does not, from the consumer's view, per `docs/agents/clients.md` → "What is breaking".
- Server compatibility:
  - works with any Pidgey serving `POST /v1/messages`;
  - never calls `GET /v1/openapi.json` at runtime;
  - duplicate-free retries need `Idempotency-Key` support.
- The Node.js 22.12 floor; raising it is breaking.
- Forward compatibility:
  - the success body is passed through;
  - an unknown `SMTP_*` code follows its status (retried only on `503`/`504`);
  - other unknown codes surface as received;
  - a new request field needs a client release (the body is a whitelist).
- The `/v1` additive-only guarantee and API limits are a link to `../pidgey-api/limits-and-compatibility.md`.

## Files to Change
- `docs/guides/pidgey-nodejs/idempotency.md` — new part.
- `docs/guides/pidgey-nodejs/errors.md` — new part.
- `docs/guides/pidgey-nodejs/limits-and-compatibility.md` — new part.
