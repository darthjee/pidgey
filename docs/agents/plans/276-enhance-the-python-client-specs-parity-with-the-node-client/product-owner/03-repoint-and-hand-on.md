# Repoint packaging.md and hand constraints on

`packaging.md` still says several things are "#276's". Repoint each to the decision now in `library.md` / `errors-and-retry.md`:

- *HTTP layer* table rows (redirects, timeouts, sent vs. not sent);
- *Edge cases*: the trust store / `ssl.SSLContext` item (decided: no option, `SSL_CERT_FILE`), the stale keep-alive item (decided: the readability probe, the residual race is ambiguous; connection keeping itself stays #283's), several addresses (decided: accepted, documented);
- *Constraints handed on*: the #276 bullet becomes a pointer to the decisions.

Record the constraints #276 hands to other open sub-issues next to their markers, as context sentences that do not answer those markers:

- `library.md` *Performance and security* (#283): a client created before `fork()` (gunicorn `--preload`) must not share a kept socket between processes; the body cap is the one the classification refers to; `repr(PidgeyError)` never shows `body`.
- `testing.md` *Tests* (#279): the required cases listed in the issue's *Testing strategy*.
- `development.md` *Lint and types* (#280): `datamodel-code-generator` and `jsonschema` are pinned development dependencies, and the generated module's formatting must stay byte-stable for the up-to-date check.
- `django.md` *Backend* (#277): the client options it may expose as settings, including `total_timeout`.

## Files to Change
- `docs/agents/specs/python-client/packaging.md` — repoint the #276 references.
- `docs/agents/specs/python-client/library.md` — the #283 context sentences.
- `docs/agents/specs/python-client/testing.md` — the #279 required cases.
- `docs/agents/specs/python-client/development.md` — the #280 context.
- `docs/agents/specs/python-client/django.md` — the #277 context.
