# Integration support: gating, seed and Mailpit helper

Create `clients/python/tests/integration/__init__.py` and `clients/python/tests/integration/conftest.py`, ported from `clients/scripts/integration_support.mjs` and `integration_seed.mjs`. The spec's reasons for a separate Python seed: the `clients_python` container has no Node, and tokens must stay in memory.

**Gating** (same contract as `integrationEnv()`):

- Read `PIDGEY_INTEGRATION_URL` and `PIDGEY_INTEGRATION_MAILPIT_URL` (trailing slashes stripped).
- If both are set, run.
- If a variable is missing and `PIDGEY_INTEGRATION != "required"`, skip every integration test (`pytest.skip` from the session fixture, or a `pytest_collection_modifyitems` skip marker) with a reason naming `PIDGEY_INTEGRATION_URL`.
- If a variable is missing and `PIDGEY_INTEGRATION == "required"`, fail the session (`pytest.fail` in the session fixture, or `pytest.UsageError` at configure time), naming the missing variable, never a value.

**Seed** (session-scoped fixture, standard-library `urllib.request` + `http.cookiejar` or a manual `Cookie` header, JSON bodies):

1. `POST /auth/register.json` for organization A (unique email per run, e.g. with `uuid4`). Keep the `access_token` cookie.
2. `GET /integrations.json`: the default integration id.
3. `POST /integrations/<id>/smtp-connections.json` with `{name: "Mailpit", host: "mailpit-plain", port: 2025, encryption: "none", fromAddress: "noreply@example.com"}`, then `POST /smtp-connections/<id>/activate.json`.
4. `POST /api-tokens.json` `{name, scopes: ["send"], integrationIds: [id]}` twice: an active token and a token to revoke. Then `DELETE /api-tokens/<revoked id>.json`.
5. Register organization B and create one token on its default integration: the no-connection token.
6. Return a frozen dataclass with `url`, `mailpit_url`, `token`, `revoked_token`, `no_connection_token`. Give it `repr=False` on the token fields, so a failure repr can never print a token.

Match `integration_seed.mjs` exactly on paths and payloads (read it). A seed failure raises with `"<METHOD> <path> answered <status> <error code>"` (or `could not be sent (<reason>)`) only: no body, cookie or token. Raise it from an exception chain that drops the `HTTPError` (`raise ... from None`) so the traceback cannot show the response.

**Helpers** (plain functions in the conftest or `tests/integration/support.py`, importable by both test modules):

- `unique_subject(prefix)`: `f"{prefix} {uuid4()}"`.
- `find_messages(mailpit_url, subject)`: `GET /api/v1/search?query=subject:"<subject>"` (quotes stripped from the subject, URL-encoded as in Node), then filter on an exact `Subject` match.
- `wait_for_message(mailpit_url, subject, timeout=10.0)`: poll about every 250 ms until there is at least one match. Fail if there are none after the timeout or more than one.
- A `client_for(token)` fixture or helper: `PidgeyClient(token=..., base_url=env.url, allow_insecure_http=True, max_retries=0)`.

## Files to Change

- `clients/python/tests/integration/__init__.py` — new, empty (package for mypy's `tests.*` override).
- `clients/python/tests/integration/conftest.py` — new: gating, session seed fixture, client fixture.
- `clients/python/tests/integration/support.py` — new (optional): `unique_subject`, `find_messages`, `wait_for_message`, if keeping them out of the conftest reads better.
