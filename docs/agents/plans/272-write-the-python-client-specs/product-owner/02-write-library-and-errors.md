# Write the library and errors files

Create the two client-behaviour files. State what is decided; mark the rest, referencing `docs/agents/clients/nodejs.md` as the model the decision will start from.

`docs/agents/specs/python-client/library.md`:
- Decided: `POST /v1/messages` only; the v1 field whitelist (`to` single address, `subject` ≤ 255 characters, `text`, `html`, at least one of `text`/`html`) per `docs/agents/api/endpoints/sending.md`; `Authorization: Bearer <token>`; synchronous API; usable without Django.
- `**Pending decision** (#276)`: constructor options and `send` signature/result; request headers (`Idempotency-Key`, `User-Agent`); timeout and redirect behaviour; cleartext-transport rule; how the OpenAPI document (`GET /v1/openapi.json`, `docs/agents/api/endpoints/openapi.md`) is used for types.
- `**Pending decision** (#283)`: token handling (logs, `repr()`, exception messages), connection reuse, response body cap, thread-safety of a shared client.

`docs/agents/specs/python-client/errors-and-retry.md`:
- Decided: the error envelope and codes come from `docs/agents/api/conventions/errors.md` and `docs/agents/email/failures.md`.
- `**Pending decision** (#276)`: error class(es), attributes and client-local codes; failure classification (ambiguous vs. unambiguous, `possiblySent`); retry policy, backoff and `Idempotency-Key` per send.

## Files to Change
- `docs/agents/specs/python-client/library.md` — new.
- `docs/agents/specs/python-client/errors-and-retry.md` — new.
