# Library decisions

In `library.md`, replace each #276 marker with the matching decision from the issue's **Solution**:

- **Surface**: exports (`PidgeyClient`, `PidgeyError`, `__version__`); the keyword-only constructor with the options table (including `total_timeout`) and its validation (`CLIENT_CONFIGURATION`, nothing echoed; token strip + visible ASCII; `base_url` without userinfo, query or fragment); `send(*, to, subject, text=None, html=None, idempotency_key=None)` with the `str`-or-`None` type check and the API as the only value validator; the `dict` result typed `SendResult`; `close()` and the context manager; TLS always verified, no `ssl_context` / verify-off option, `SSL_CERT_FILE` / `SSL_CERT_DIR` for a private CA; the rejected alternatives. Add a short usage example (mirroring the Node *Usage* block) at the top of the section.
- **Request headers**: the header list, the `Idempotency-Key` rule (caller key format, one `uuid4` per `send`), `User-Agent: pidgey-client-python/<version>`, and the UTF-8 `ensure_ascii=False` body with its reason.
- **Timeouts and redirects**: the per-attempt `timeout` across phases, `total_timeout` (semantics, the 91.5 s worst case, the gunicorn example, why it deviates from Node, rejected alternatives), several addresses, 3xx as `INVALID_RESPONSE`, and the stale keep-alive probe.
- **Cleartext rule**: the rule, the exempt and non-exempt host lists (including `127.1`), rejected alternatives.
- **OpenAPI document**: the generated `TypedDict` module (`src/pidgey_client/_types_v1.py`, `datamodel-code-generator`, pinned, committed, never hand-edited), `SendResult` / `SmtpReply` typing, never read at runtime, the contract test with `jsonschema`, rejected alternatives.
- Add a `## Deviations from the Node client` section with the issue's table, and point the intro paragraph ("a Python idiom may differ where #276 says so") at it.
- Leave the *Performance and security* marker (#283) untouched.

## Files to Change
- `docs/agents/specs/python-client/library.md` — the five #276 decisions, the usage example and the deviations table.
