# Python Client: Testing and CI (spec)

Part of the [Python client spec](../python-client.md). How the Python client is tested and which
CI jobs run its checks. Its development image and static checks are in
[development.md](development.md); the Django backend's required test cases are in
[django.md > Testing](django.md#testing).

The model is the Node.js clients: real HTTP against an in-process server, 100 % coverage, a pack
smoke test, integration specs against a real Pidgey, and the `clients_checks` and
`clients_integration` CI jobs ([clients.md](../../clients.md#testing-approach),
[clients.md](../../clients.md#integration)). For Python, the tests, the build smoke check and the
integration tests are decided here; the CI jobs are still pending ([CI](#ci)).

## Decided

- **No real external service.** The tests never call a real external service (no real SMTP
  server, no public Pidgey, no package index).
- **Through `make tests`.** The checks run through `make tests`, like `make clients-checks` for
  the Node clients ([clients.md](../../clients.md#checks)).
- **pytest** with a small set of development dependencies
  ([Framework and tools](#framework-and-tools)).
- **Real HTTP against a local server, never mocked**
  ([Local test server](#local-test-server)).
- **100 % line and branch coverage** with `coverage.py`, unit run only ([Coverage](#coverage)).
- **An offline build smoke check** with committed file lists
  ([Build smoke check](#build-smoke-check)).
- **Integration tests against a real Pidgey**, never counted for coverage
  ([Integration tests](#integration-tests)).

## Tests

The Node clients' contract spec checks their fixtures against the committed OpenAPI document
([clients/nodejs.md](../../clients/nodejs.md#contract-spec)); how the Python client uses the
document is owned by [library.md](library.md#openapi-document).

The choice of HTTP layer requires transport cases against a real local server, and a build smoke
check that also proves the zero-dependency rule and checks which files ship
([packaging.md](packaging.md#constraints-handed-on)).

The surface, errors and retry policy add these required cases, beyond those of packaging.md:

- each row of the [failure classification](errors-and-retry.md#failure-classification) table;
- the [retry decision order](errors-and-retry.md#retry-policy-and-idempotency-key), including an
  unknown `SMTP_*` on `502`, `503` and `504`;
- `total_timeout` stopping before a backoff or an attempt that cannot fit, and cutting an
  attempt's deadline;
- the backoff cap, tested with a tiny `retry_delay` and a spy on the sleep, as Node;
- the [cleartext](library.md#cleartext-rule) exempt and non-exempt host set;
- the `base_url` userinfo and query refusals;
- the option type checks (`True` refused as an `int`);
- the stale-connection probe: the server closes an idle keep-alive connection, then the next
  `send` succeeds on a fresh one;
- a `PidgeyError` pickle round trip;
- a non-ASCII body sent as UTF-8;
- `__version__` equal to `pyproject.toml`;
- the generated types up to date, and the contract test
  ([library.md](library.md#openapi-document)).

The Django backend adds its own required cases ([django.md > Testing](django.md#testing), #277):

- **with Django** (a development dependency, `settings.configure()`, the real `send_mail`,
  `EmailMessage.send()` and `get_connection()` against the same real local server): every row of
  the mapping table, the fan-out order and deduplication, each refusal (the batch checked before
  any request), the return count, `fail_silently` both ways (the failed request logged without an
  address), `ImproperlyConfigured` also with `fail_silently=True`, and each setting and its
  keyword override;
- **without Django:** in the build smoke check, the wheel installed without the extra,
  `"django" not in sys.modules` after importing `pidgey_client`, and the `ImportError` install
  hint for `import pidgey_client.django`.

The decisions below (#279) cover how those cases are run. The linter, formatter and type checker
are decided by #280 in [development.md > Lint and types](development.md#lint-and-types), and the
CI jobs stay with #281 (see [CI](#ci)).

### Framework and tools

**Decision: pytest**, with these development dependencies in the Poetry group, each pinned by
`poetry.lock`:

| Dependency | Why |
| --- | --- |
| `pytest` | Test runner. Fixtures give the per-test server and its teardown; `parametrize` turns the failure-classification and retry-decision tables into one case per row. |
| `coverage` | Coverage measurement and threshold (see [Coverage](#coverage)). |
| `pytest-timeout` | A per-test ceiling (`timeout = 10` s in `pyproject.toml`), so a hung keep-alive socket or a missed deadline fails one test instead of hanging the checks. |
| `trustme` | Generates an in-memory test CA and server certificate for the TLS cases (see [Local test server](#local-test-server)). |
| `django` | Already decided by #277 ([django.md > Testing](django.md#testing)). |
| `poetry-core` | In the range of `[build-system]`, so the smoke check can rebuild the sdist offline with `--no-build-isolation` (see [Build smoke check](#build-smoke-check)). |

Configuration lives in `pyproject.toml` (`[tool.pytest.ini_options]`, `[tool.coverage.*]`): no
`pytest.ini`, `setup.cfg` or `.coveragerc`.

**Rejected:**

- `unittest` alone: no extra dependency, but table-driven cases need `subTest` and hand-written
  setup and teardown for the server, and it has no per-test timeout.
- `pytest-cov`: one more plugin for what `coverage run -m pytest` already does.
- `pytest-xdist`: the suite is small and fast; parallel runs add port and timing noise for no
  gain.
- `pytest-django`: it expects a settings module and a database. The backend needs neither, and
  `settings.configure()` plus `django.test.override_settings` is enough.
- `pytest-socket`: the "no real external service" rule is kept by the design (every target is
  `127.0.0.1`) and by review; not worth one more dependency.

### Layout

```text
clients/python/tests/
  conftest.py                # shared fixtures: server, tls_server, the fake clock
  support/
    server.py                # the scripted local HTTP(S) test server
  unit/                      # mirrors pidgey_client/ module by module
    test_client.py
    test_errors.py
    ...
    django/
      conftest.py            # settings.configure() once for the session
      test_email_backend.py
  integration/
    conftest.py              # gating and seed (see Integration tests)
    test_send.py
    test_django_send.py
```

- `testpaths = ["tests/unit"]`: a bare `pytest` and the coverage run only collect unit tests.
  The integration script names `tests/integration` explicitly.
- Unit test files mirror the package modules, as the Node specs mirror the source tree.
- The tests are not shipped: the wheel holds `pidgey_client` only
  ([packaging.md](packaging.md#constraints-handed-on)), and the sdist's content is fixed by the
  expected-file list.

**Rejected:** a pytest marker (`-m integration`) to separate the integration tests: easy to
forget in an `addopts` override. Separate folders cannot be mixed by mistake.

### Local test server

**Decision: real HTTP against a local server, never mocked HTTP.** This confirms #276's
constraint ([packaging.md](packaging.md#constraints-handed-on)).

- `tests/support/server.py`: an `http.server.ThreadingHTTPServer` subclass running in a daemon
  thread, `protocol_version = "HTTP/1.1"` (keep-alive, needed for the stale-connection probe).
- **Address:** it binds `("127.0.0.1", 0)`, and the client under test targets
  `http://127.0.0.1:<port>`, never `localhost` (IPv6-first resolution) and never a fixed port
  (collisions). This is the Node rule.
- **Scripted per test:** the test queues one behaviour per expected request: a status, headers
  and body (JSON envelope, non-JSON, oversized, 3xx), a delay before answering, a drip (one byte
  at a time, slower than the deadline), a drop after reading the request, or a close of an idle
  keep-alive connection. A request beyond the script answers `500` and fails the test at
  teardown.
- **Records every request** (method, path, headers, raw body) for the test to assert on: the
  receiver is the test itself.
- **TLS:** a `tls_server` fixture wraps the same server with a `trustme` certificate for
  `127.0.0.1`. Without trusting the CA, the client hits the TLS verification failure (classified
  as not sent). With the CA file in `SSL_CERT_FILE` (set with `monkeypatch`), a send succeeds,
  which proves the README's private-CA claim.
- **Refused port:** bind a socket on port `0`, read its port, close it, then send to it.
- **Teardown:** the helper tracks every accepted socket and closes them all, then calls
  `shutdown()` and `server_close()`, the counterpart of Node's `closeAllConnections()` before
  `close()`. An idle keep-alive socket never outlives its test.

**Rejected:**

- `responses` / `respx` (#271's suggestion): they patch `requests` and `httpx`, and the client
  uses neither (its HTTP layer is `http.client`, [packaging.md](packaging.md#http-layer)). They
  also cannot prove a redirect not followed, timeouts, drips or drops.
- `unittest.mock` on `http.client`: same reason. Only a real socket proves the transport
  classification.
- `pytest-httpserver` (werkzeug): adds a dependency tree, and it cannot easily script
  connection drops, drips or idle closes.
- A mock-server container (WireMock, MockServer): rejected for Node for the same reasons
  ([clients.md](../../clients.md#testing-approach)).
- A committed self-signed certificate and key: secret scanners flag the key, and it expires.

### Coverage

**Decision: 100 %**, lines and branches, with `coverage.py`, as the Node clients' 100 % with
`c8`.

- `[tool.coverage.run]`: `branch = true`, `source = ["pidgey_client"]`.
- `[tool.coverage.report]`: `fail_under = 100`, `show_missing = true`, and an `exclude_also`
  for `if TYPE_CHECKING:`.
- An unreachable line takes `# pragma: no cover` **with a reason on the same line**, as Node's
  `c8 ignore` comment.
- The generated module `_types_v1.py` is measured too. It is declarations only, covered by
  import, so it needs no exclusion.
- `python_checks.sh` runs `coverage run -m pytest` then `coverage report`. Only this unit run
  counts. The integration tests and the smoke check never do.
- The Django backend counts toward the 100 %: Django is a development dependency, so its tests
  always run.

**Rejected:** a lower threshold or a separate threshold for the Django module (Node rejected 95 %
and 90 % floors too); merging integration coverage.

### Fast backoff and timeouts

**Decision:** no fake-time library. The client calls `time.sleep()` and `time.monotonic()`
through the `time` module (never `from time import sleep`), so a test can patch them on the
client's module with `monkeypatch`.

- **Backoff and retry decisions:** a tiny `retry_delay` plus a spy on `time.sleep` that records
  the requested durations without sleeping, as Node's spy. The cap test asserts the recorded
  `min(retry_delay * 2**(n-1), 8.0)` values.
- **`total_timeout` before a backoff or an attempt:** a fake clock fixture, where `sleep(s)`
  advances `monotonic()` by `s`. It checks that no wait or attempt starts when the time left
  cannot cover it, and that the last error is raised.
- **Per-attempt deadline and `total_timeout` cutting an attempt:** real time against the local
  server (a stall or a drip), because the deadline is enforced by the socket timeout. Values are
  sub-second (e.g. `timeout=0.2`), and the assertions only use generous **upper** bounds, never a
  tight lower bound, so a slow CI box cannot flake them.

**Rejected:**

- `freezegun` / `time-machine`: they do not move socket timeouts, which are the part that needs
  real time, and they add a dependency.
- Public `sleep` or `clock` constructor parameters: they would widen the surface for tests only.

### Django test setup

**Decision:**

- `tests/unit/django/conftest.py` calls `settings.configure()` once per session (it can only be
  called once per process) with the minimal settings (no apps, no database), then
  `django.setup()`. Each test sets its Pidgey settings with `override_settings`, pointing
  `PIDGEY_BASE_URL` at the local test server.
- The core unit tests never depend on Django being configured. The "without Django" cases stay
  in the build smoke check, already decided by #277.
- The Django version used locally is the one in `poetry.lock`. Running the backend tests with
  Django 5.2 on the floor and with the newest Django on the newest Python is #281's CI matrix
  (see [CI](#ci)).

### Build smoke check

**Decision:** `clients/scripts/python_smoke_test.sh`, run by `python_checks.sh` after the tests
and coverage, offline, in the `clients_python` container. It needs no network and no package
index:

1. `poetry build` the sdist and the wheel into a temporary folder.
2. **Expected-file lists:** compare the sorted member names of the wheel and of the sdist (with
   the `pidgey_client-<version>` prefix stripped, so a version bump needs no list change) with
   the committed `clients/python/wheel-files.txt` and `clients/python/sdist-files.txt`. These are
   the counterpart of Node's `pack-files.txt`, regenerated with a documented one-liner. They also
   guard the release (#282). Both lists include the `py.typed` marker (`pidgey_client/py.typed`
   in the wheel, `src/pidgey_client/py.typed` in the sdist), so a missing marker fails the check
   ([development.md](development.md#pytyped)).
3. **Wheel, clean environment:** `python -m venv` (no system site packages), then
   `pip install --no-index <wheel>` **without** `--no-deps`. Any runtime dependency would make
   this offline install fail, which proves the zero-dependency rule. Then, in that interpreter:
   - `import pidgey_client` works, and `pidgey_client.__version__ ==
     importlib.metadata.version("pidgey-client")`;
   - `"django" not in sys.modules`;
   - `import pidgey_client.django` raises the `ImportError` with the install hint.
4. **Sdist:** build a wheel from the sdist offline (`pip wheel --no-deps --no-build-isolation
   --no-index`, using the `poetry-core` of the development virtualenv). Its member list must be
   identical to the wheel from step 1, which proves the sdist is complete. Then install it in
   a second clean venv and import `pidgey_client`.
5. **The `django` extra:** check the wheel's `METADATA`: `Provides-Extra: django`, exactly one
   `Requires-Dist: django>=5.2; extra == "django"`, and **no** unconditional `Requires-Dist`.
   Installing the extra for real needs Django from an index, which the offline rule forbids.
   The unit tests already exercise `pidgey_client.django` with Django installed, and step 2
   proves the module ships.

A failure prints one line naming the failed step and the offending file or value, as
`smoke_test.sh` does.

**Rejected:**

- Installing `pidgey-client[django]` from the index in the smoke check: it breaks the "no
  package index" rule and makes the checks depend on the network.
- `twine check` and `check-wheel-contents`: two more tools. `twine check` (README rendering)
  belongs to the release (#282), and the file lists cover wheel contents.
- Testing the sdist only through `pip install <sdist>`: with build isolation, pip fetches
  `poetry-core` from the index.

### Integration tests

**Decision: yes, against the real Pidgey integration stack**, as for the Node clients.

- **Where:** `clients/python/tests/integration/`, run by `clients/scripts/python_integration.sh`
  inside the `clients-integration` target, after the Node script, against the same
  `integration_app` stack
  ([development.md](development.md#makefile-targets-and-scripts)). They never count for
  coverage.
- **Cases (library):** the Node cases. A successful send, asserted through Mailpit's HTTP API
  (exactly one message with a per-run unique subject). The same `Idempotency-Key` and body
  replayed (`replayed` true, still one message). The same key with another body
  (`422 IDEMPOTENCY_KEY_REUSED`). An organization without an SMTP connection
  (`409 NO_SMTP_CONNECTION`, `possibly_sent=False`). A revoked token (`401 UNAUTHORIZED`).
  `409 IDEMPOTENCY_KEY_IN_USE` is not covered, as in Node: it needs a send still in flight.
- **Case (Django):** one `send_mail` through `pidgey_client.django.EmailBackend` reaches Mailpit.
  This is the only end-to-end proof of the first consumer's path.
- The clients are built with `allow_insecure_http=True`: the stack is plain HTTP on a
  non-loopback host.
- **Gating:** the same contract as Node's `integration_support.mjs`. With
  `PIDGEY_INTEGRATION_URL` unset and `PIDGEY_INTEGRATION` not `required`, every case is
  skipped. With `PIDGEY_INTEGRATION=required` (set by the script), any missing variable fails
  the run, naming the variable, never a value.
- **Seed:** a session-scoped fixture in `tests/integration/conftest.py` creates fresh
  organizations, the tokens and the revoked token through the admin JSON API, with the standard
  library's `urllib`, so reruns never collide. The tokens stay in the test process memory: no
  token file, nothing printed. A seed failure reports the method, path, status and error code
  only. No test asserts on a value that contains a token, so pytest's assertion output can never
  show one.

**Rejected:**

- Reusing `integration_seed.mjs`: the `clients_python` container has no Node, and handing the
  tokens across containers would mean a token file in a bind-mounted folder of the working tree.
  The Python seed duplicates about 150 lines, which is accepted to keep the tokens in memory.
- No integration tests: the epic's goal is a working client for Majora, and only a real Pidgey
  proves the idempotency replay and the error envelope end to end.
- A separate `clients-python-integration` target: already rejected in
  [development.md](development.md#makefile-targets-and-scripts).

### Edge cases, performance and security

- **Timing flakiness:** sub-second real waits, upper bounds only (see
  [Fast backoff and timeouts](#fast-backoff-and-timeouts)), and `pytest-timeout` as the backstop.
- **Port collisions:** port `0` everywhere, including the refused-port case.
- **Leaked threads or sockets:** daemon server threads, every accepted socket closed at teardown.
- **Unscripted requests:** answered `500` and reported at teardown, so an unexpected retry fails
  loudly.
- **Python minor differences** (3.11 to newest): the tests use no API newer than 3.11. The
  version matrix is #281's.
- **Runtime:** the unit suite stays quick enough for every `make tests` run. No test sleeps for
  real except the sub-second deadline cases, and the backoff is spied.
- **No secrets in tests:** placeholder tokens (`pdg_example…`), certificates generated in memory
  by `trustme` (no key committed), integration tokens in memory only.
- **No network:** every unit target is `127.0.0.1`, and the smoke check installs with
  `--no-index`.

## CI

The matrix is the floor (3.11), the house version (3.12) and the newest stable minor, with
integration and coverage on the house version ([packaging.md](packaging.md#python-versions)).

**Django matrix** (constraint from #277, [django.md > Testing](django.md#testing)): the Django
backend's tests run with Django 5.2 on the Python floor (3.11) and with the newest stable Django
on the newest Python.

**Pending decision** (#281): which CircleCI jobs run the Python client's checks, on which Python versions, and is its coverage uploaded?
