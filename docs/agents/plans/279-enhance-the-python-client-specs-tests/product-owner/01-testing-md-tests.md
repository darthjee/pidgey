# Write the Tests decisions in testing.md

In `docs/agents/specs/python-client/testing.md`:

- Add to `## Decided` one bullet per headline decision, each linking to its subsection: pytest;
  real HTTP against a local server, never mocked; 100 % line and branch coverage with
  `coverage.py`; an offline build smoke check with committed file lists; integration tests
  against a real Pidgey, never counted for coverage.
- Keep the existing intro of `## Tests` (the contract spec pointer, the transport and smoke
  constraints) and the two lists of required cases (library and Django). Then replace the
  `**Pending decision** (#279)` paragraph with these subsections, transcribed from the issue's
  **Solution** (each with its decision, details and `**Rejected:**` list):
  - `### Framework and tools`: pytest, the development dependencies table (`pytest`, `coverage`,
    `pytest-timeout` at 10 s, `trustme`, `django`, `poetry-core`), configuration in
    `pyproject.toml` only. Rejected: `unittest` alone, `pytest-cov`, `pytest-xdist`,
    `pytest-django`, `pytest-socket`.
  - `### Layout`: the `tests/` tree (`conftest.py`, `support/server.py`, `unit/` mirroring
    `pidgey_client/` with `unit/django/`, `integration/`), `testpaths = ["tests/unit"]`, tests
    not shipped. Rejected: a pytest marker to separate integration tests.
  - `### Local test server`: `ThreadingHTTPServer` in a daemon thread, HTTP/1.1, `127.0.0.1` and
    port `0`, scripted behaviours, recorded requests, the `tls_server` fixture with `trustme`
    (verification failure, and the `SSL_CERT_FILE` success case), the refused-port recipe, the
    teardown that closes every accepted socket, unscripted requests answered `500` and failed at
    teardown. Rejected: `responses`/`respx` (they patch `requests`/`httpx`, not `http.client`),
    `unittest.mock` on `http.client`, `pytest-httpserver`, a mock-server container, a committed
    self-signed key.
  - `### Coverage`: `coverage run -m pytest` then `coverage report`; `branch = true`,
    `source = ["pidgey_client"]`, `fail_under = 100`, `show_missing`, `exclude_also` for
    `if TYPE_CHECKING:`; `# pragma: no cover` with a reason on the same line; `_types_v1.py`
    measured; only the unit run counts; the Django module counts. Rejected: lower or separate
    thresholds, merging integration coverage.
  - `### Fast backoff and timeouts`: `time.sleep` and `time.monotonic` called through the `time`
    module; a sleep spy for backoff and its cap; a fake clock fixture for `total_timeout` before
    a wait or an attempt; real time only for socket deadlines, sub-second values, upper-bound
    assertions only. Rejected: `freezegun`/`time-machine`, public sleep or clock parameters.
  - `### Django test setup`: `settings.configure()` once per session in
    `tests/unit/django/conftest.py`, `django.setup()`, `override_settings` per test pointing at the
    local server; core tests independent of Django; the locked Django locally, the version matrix
    being #281's (link to `#ci`).
  - `### Build smoke check`: `clients/scripts/python_smoke_test.sh`, run by `python_checks.sh`
    after tests and coverage, offline; the five steps (build; `wheel-files.txt` and
    `sdist-files.txt` compared with the version prefix stripped; clean venv and
    `pip install --no-index` without `--no-deps` plus the import, `__version__`, no-Django and
    install-hint checks; the sdist rebuilt offline with `--no-build-isolation` must match the
    wheel's members and import in a second clean venv; the wheel `METADATA` check of the `django`
    extra and no unconditional `Requires-Dist`); one-line failure messages. Rejected: installing
    the extra from an index, `twine check` / `check-wheel-contents` (README rendering belongs to
    #282), `pip install <sdist>` with build isolation.
  - `### Integration tests`: `tests/integration/`, run by `python_integration.sh` (link to
    `development.md#makefile-targets-and-scripts`); the Node cases (success, replay, reused key,
    no SMTP connection, revoked token; `IDEMPOTENCY_KEY_IN_USE` not covered) and one Django
    `send_mail`; `allow_insecure_http=True`; gating identical to Node's
    `integration_support.mjs`; the session-scoped Python seed through the admin JSON API with
    `urllib`, tokens in memory only, failures reporting method, path, status and code, and no
    assertion on a value containing a token. Rejected: reusing `integration_seed.mjs`, no
    integration tests (link to the rejected separate target in `development.md`).
  - `### Edge cases, performance and security`: flaky timing, port collisions, leaked threads and
    sockets, unscripted requests, no API newer than 3.11; quick suite, no secrets (`pdg_example…`,
    in-memory certificates, in-memory integration tokens), no network.
- Update the file's opening paragraph to mention the build smoke check and integration tests as
  decided, keeping the Node model sentence.

## Files to Change

- `docs/agents/specs/python-client/testing.md` — the `## Decided` bullets, the `## Tests`
  subsections replacing the #279 marker, the opening paragraph.
