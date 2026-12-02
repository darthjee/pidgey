# Errors and retry decisions

In `errors-and-retry.md`, replace each #276 marker with the matching decision from the issue's **Solution**:

- **Error class and codes**: one `PidgeyError(Exception)`; its attributes (always set, `None` for none), `str()` and `repr()`; `code` as a plain `str`; the client-local codes `CLIENT_CONFIGURATION`, `NETWORK_ERROR`, `INVALID_RESPONSE` and why `ABORTED` is dropped; cause chaining; pickling; interrupts propagating unwrapped; the rejected hierarchy.
- **Failure classification**: the phase-rule table (connect failures not sent; from `request()` on ambiguous; the envelope, 3xx, 2xx and body-cap rows, the cap value referring to #283's marker) and the deviation that a connect timeout is not ambiguous.
- **Retry policy and Idempotency-Key**: defaults, the backoff formula in seconds, the six-step decision order, the outcome rule, the interaction with `total_timeout` (no backoff or attempt that cannot fit; link to `library.md`), and rejected alternatives (jitter, retries off by default).

## Files to Change
- `docs/agents/specs/python-client/errors-and-retry.md` — the three #276 decisions.
