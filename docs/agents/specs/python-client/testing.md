# Python Client: Testing and CI (spec)

Part of the [Python client spec](../python-client.md). How the Python client is tested and which
CI jobs run its checks. Its development image and static checks are in
[development.md](development.md); the Django backend's required test cases are in
[django.md > Testing](django.md#testing).

The model is the Node.js clients: real HTTP against an in-process server, 100 % coverage, a pack
smoke test, integration specs against a real Pidgey, and the `clients_checks` and
`clients_integration` CI jobs ([clients.md](../../clients.md#testing-approach),
[clients.md](../../clients.md#integration)). For Python, the tests, the build smoke check, the
integration tests and the CI jobs ([CI](#ci)) are decided here.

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
- **CI:** a `clients_python_checks` job run on a matrix of three images (Python 3.11, 3.12 and
  3.15), with the integration tests and the coverage upload on the house version only
  ([CI](#ci)).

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
  ([library.md](library.md#openapi-document));
- the performance and security cases (decided by #283,
  [library.md](library.md#performance-and-security)), against the local server, which counts the
  TCP connections it accepts:
  - `repr(client)`, the `str` and `repr` of each `PidgeyError` code, and `vars(client)` never
    contain the token;
  - `pickle.dumps(client)` (every protocol) and `copy.copy` / `copy.deepcopy` of the client raise
    `TypeError`, and so do `pickle.dumps`, `copy.copy` and `copy.deepcopy` of a `_Secret`
    (`__reduce__`, `__reduce_ex__`, `__copy__`, `__deepcopy__`);
  - a connect failure, a read timeout and a malformed body: `__cause__` has the original type and
    message, and every exception of the chain (`__cause__` and `__context__`, recursively) has
    `__traceback__ is None`; the `PidgeyError`'s own `__context__` is `None`;
  - **no frame holds the token:** for each failure above, and for a `CLIENT_CONFIGURATION` raised
    by another bad option (for example `base_url`), walk the `__traceback__` frames of the
    `PidgeyError` and of the whole `__cause__` / `__context__` chain and scan every `f_locals`
    value (recursively into `str`, `bytes`, `tuple`, `list` and `dict` values) for the token:
    none contains it;
  - a token shorter than 16 characters, or with a character outside `[\x21-\x7E]`, is
    `CLIENT_CONFIGURATION` without the token in the message;
  - a server echoing the token in an error body and in a 2xx body: `[redacted]` everywhere (the
    message, `details`, `smtp`, `body` and the result), in each form: verbatim, JSON-escaped (a
    token holding `"` and `\`), JSON-escaped with `\/`, and URL-encoded (a token holding `/`,
    `+` and `%`, in both hex cases);
  - a server dripping the response body one byte at a time, each pause shorter than `timeout`:
    the attempt ends at about `timeout`, not after the sum of the pauses;
  - a body over 64 KiB, chunked and with `Content-Length`: `INVALID_RESPONSE` and the connection
    dropped; `body` cut at 4 KiB without splitting a multi-byte character, and `body_truncated`;
  - two sequential sends reuse one TCP connection;
  - N concurrent threads on one client all succeed, and at most 10 idle connections remain;
  - after `os.fork()` (POSIX only), the child's send opens a new connection, also when another
    thread held the pool lock at the moment of the fork (the child's send completes, no
    deadlock);
  - `Connection: close` and errors drop the connection.

The Django backend adds its own required cases ([django.md > Testing](django.md#testing), #277):

- **with Django** (a development dependency, `settings.configure()`, the real `send_mail`,
  `EmailMessage.send()` and `get_connection()` against the same real local server): every row of
  the mapping table, the fan-out order and deduplication, each refusal (the batch checked before
  any request), the return count, `fail_silently` both ways (the failed request logged without an
  address), `ImproperlyConfigured` also with `fail_silently=True`, each setting and its
  keyword override (`get_connection(token=...)` is a `TypeError`), `PIDGEY_TOKEN` cleansed by
  `SafeExceptionReporterFilter`, a debug report of a configuration error showing no frame
  variable holding the token, two `send_mail` calls with the same settings sharing one client
  (one TCP connection) while `override_settings` yields another (also when only
  `PIDGEY_ALLOW_INSECURE_HTTP` changes), the client cache bounded at 8 entries with the evicted
  client closed, and a fork with the cache lock held by another thread (decided by #283);
- **without Django:** in the build smoke check, the wheel installed without the extra,
  `"django" not in sys.modules` after importing `pidgey_client`, and the `ImportError` install
  hint for `import pidgey_client.django`.

The decisions below (#279) cover how those cases are run. The linter, formatter and type checker
are decided by #280 in [development.md > Lint and types](development.md#lint-and-types), and the
CI jobs are decided by #281 in [CI](#ci).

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
    test_django_import.py    # the lazy import and the missing-Django hint
    ...
    django/
      conftest.py            # settings.configure() once for the session
      test_backend.py
      test_mapping.py
      test_settings.py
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
  in the build smoke check, already decided by #277. For the 100 % coverage of the import guard,
  one unit test also hides Django (`sys.modules["django"] = None`) and checks the `ImportError`
  hint.
- The Django version used locally is the one in `poetry.lock`. Running the backend tests with
  Django 5.2 on the floor and with the newest Django on the newest Python is done by the CI
  matrix ([Django per Python version](#django-per-python-version)).

### Build smoke check

**Status:** built (#353) and described in
[clients/python.md](../../clients/python.md#build-smoke-check).

**Decision:** `clients/scripts/python_smoke_test.sh`, run by `python_checks.sh` after the tests
and coverage, offline, in the `clients_python` container. It needs no network and no package
index:

1. `poetry build` the sdist and the wheel into a temporary folder.
2. **Expected-file lists:** compare the sorted member names of the wheel and of the sdist (with
   `pidgey_client-<version>` replaced by `pidgey_client-VERSION` and the sdist's top folder
   stripped, so a version bump needs no list change) with
   the committed `clients/python/wheel-files.txt` and `clients/python/sdist-files.txt`. These are
   the counterpart of Node's `pack-files.txt`, regenerated with a documented one-liner. They also
   guard the release (decided by #282, [packaging.md > Releases](packaging.md#trigger-and-job-chain)).
   Both lists include the `py.typed` marker (`pidgey_client/py.typed`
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
  belongs to the release (decided by #282,
  [packaging.md > Releases](packaging.md#trigger-and-job-chain)), and the file lists cover wheel contents.
- Testing the sdist only through `pip install <sdist>`: with build isolation, pip fetches
  `poetry-core` from the index.

### Integration tests

**Status:** built (#352) and described in
[clients/python.md](../../clients/python.md#integration-tests).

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
  version matrix is in [CI](#ci).
- **Runtime:** the unit suite stays quick enough for every `make tests` run. No test sleeps for
  real except the sub-second deadline cases, and the backoff is spied.
- **No secrets in tests:** placeholder tokens (`pdg_example…`, padded to at least 16 characters), certificates generated in memory
  by `trustme` (no key committed), integration tokens in memory only.
- **No network:** every unit target is `127.0.0.1`, and the smoke check installs with
  `--no-index`.

## CI

The matrix is the floor (3.11), the house version (3.12) and the newest stable minor, with
integration and coverage on the house version ([packaging.md](packaging.md#python-versions)).

**Django matrix** (constraint from #277, [django.md > Testing](django.md#testing)): the Django
backend's tests run with Django 5.2 on the Python floor (3.11) and with the newest stable Django
on the newest Python.

Of the jobs below, `clients_python_checks` is built, with its `.circleci/config.yml` entry and
`python_checks.sh` (with its [smoke check](#build-smoke-check)), and so are the
[changes to `clients_integration`](#integration-in-ci). The remaining
`.circleci/config.yml`, `python_checks.sh` and `pyproject.toml` changes belong to the
implementation work of the epic. The PyPI release and
publish jobs are decided by #282: `python_release_build`, `python_publish_testpypi` and
`python_publish_pypi`, with the contexts `pidgey-testpypi` and `pidgey-pypi`
([packaging.md > Releases](packaging.md#trigger-and-job-chain)). Their shared, digest-pinned
executor is decided by #285 ([same section](packaging.md#trigger-and-job-chain)). `infra` owns
the jobs and `python` the package files they run
([agent.md > Boundary with `infra`](agent.md#boundary-with-infra)).

### Job

**Decision:** a new job, `clients_python_checks`, with a `python_image` parameter run as a
matrix, the counterpart of `clients_checks`. Its steps:

1. `checkout`;
2. `clients/scripts/python_checks.sh`, run directly in the CI image, as `clients_checks` runs
   `checks.sh`. It is the script behind `make clients-python-checks`
   ([development.md](development.md#makefile-targets-and-scripts)). On the house version, `make
   tests` and CI run it on the same Python and Poetry, so green locally means green in CI;
3. "Working tree unchanged" (`git status --porcelain` is empty), as `clients_checks`;
4. on the house image only (`when: equal [<house image>, << parameters.python_image >>]`), the
   coverage upload ([Coverage upload](#coverage-upload)).

**Rejected:**

- Folding the Python checks into `clients_checks`: the Node images carry no Poetry or Python
  matrix, and `checks.sh` stays Node-only
  ([development.md](development.md#makefile-targets-and-scripts)).
- Running `make clients-python-checks` (docker compose) on a machine executor: slower to boot,
  and the matrix needs one interpreter per job anyway.
- tox or nox to run the matrix inside one job: a second runner next to `python_checks.sh`,
  against the "same script locally and in CI" rule. The images already provide the interpreters.

### Images

**Decision:**

| Python | Image | Why |
| --- | --- | --- |
| 3.11 (floor) | `cimg/python:3.11.18` | Stock image, as the Node floor uses stock `cimg/node:22.12.0`. |
| 3.12 (house) | `darthjee/circleci_django:0.2.0` | The CI counterpart of the development image `darthjee/django:0.2.0` (same Python 3.12.16, same Poetry 2.5.1), as `darthjee/circleci_node:0.2.1` is for Node. |
| 3.15 (newest) | `cimg/python:3.15.2` | Stock image. No house image runs 3.15. |

All three ship Poetry 2.5.1 and git, and run as the `circleci` user. The house image has no
Django installed (checked on 2026-12-03).

- Images are pinned by **exact tag** (patch version), like `cimg/node:22.12.0` and the house
  images. No digest: the digest pin is kept for the release executor, where byte-identical
  packing matters (decided by #285,
  [packaging.md > Trigger and job chain](packaging.md#trigger-and-job-chain)).
- **Poetry** is pinned through the image tags: all three ship 2.5.1, which matches the
  development image. A tag bump that changes the Poetry major is reviewed with the bump.
- **Moving tags:** the house tag moves with the development image
  ([development.md](development.md#image)). The floor and newest tags
  are bumped by hand. The newest tag moves to the next minor once `cimg/python` publishes it,
  together with the trove classifiers ([packaging.md](packaging.md#python-versions)).

**Rejected:**

- `darthjee/circleci_python:0.2.0` for the house version: it ships `pipenv`, like
  `darthjee/python`, so it does not match the Poetry-based development image.
- `cimg/python:3.12.x` for the house version: it works, but it drifts from the development
  image, which is the reason house CI images exist.
- Floating tags (`cimg/python:3.11`): a new patch could change the interpreter or Poetry under an
  unchanged config.

### Django per Python version

`poetry.lock` resolves one version per dependency over the whole `requires-python` range. With
`django = ">=5.2"` it would pick 5.2.x everywhere, because Django 6 requires Python 3.12 or
later.

**Decision:** the development group declares Django with **multiple constraints** split on the
Python version, and does the same for `django-stubs`:

```toml
django = [
  { version = "==5.2.20", python = "<3.12" },
  { version = "==6.1.4", python = ">=3.12" },
]
django-stubs = [
  { version = "==5.2.9", python = "<3.12" },
  { version = "==6.1.3", python = ">=3.12" },
]
```

- The floor job (3.11) installs Django 5.2.x, which is Majora's line. The house (3.12) and newest
  (3.15) jobs install the newest Django locked. `make tests` (3.12) runs the newest Django too.
- Everything still comes from `poetry.lock` through `poetry sync`. CI does no extra install, so
  local and CI stay identical per Python version.
- "Newest stable Django" means the newest one in `poetry.lock`. The versions are pinned exactly,
  as for every development tool, so moving it is a change of the pin and the lock.
- The published extra stays `django>=5.2`
  ([django.md > Packaging and versions](django.md#packaging-and-versions)). The split only affects
  the development group.

**Rejected:**

- A CI-only `pip install "django==5.2.*"` override in the floor job: it mutates the locked
  virtualenv, needs a branch in `python_checks.sh` or the config, and breaks "same script, same
  result".
- A second lock file or a Poetry group per Django line: more files to keep in sync for one
  constraint that the markers express directly.

### Integration in CI

**Decision:** no new job. The existing `clients_integration` job already runs
`make clients-integration`, which runs `python_integration.sh` after the Node script
([development.md](development.md#makefile-targets-and-scripts)). In that job:

- `docker_volumes/clients_python_venv` and `docker_volumes/clients_python_poetry_cache` are
  added to the "Prepare bind-mounted volumes" step (`mkdir -p` and `chmod -R a+rwX`);
- it declares `requires: [clients_checks, clients_python_checks]`.

The Python [integration tests](#integration-tests) run in the `clients_python` compose service
(`darthjee/django:0.2.0`, Python 3.12), which is the house version required by
[packaging.md](packaging.md#python-versions).

**Rejected:** a separate `clients_python_integration` job: it would boot and prepare the
integration stack a second time. The separate Makefile target is already rejected for the same
reason.

### Coverage upload

**Decision:**

- `python_checks.sh` writes an LCOV report after `coverage report`, with
  `coverage lcov -o coverage/lcov.info` run from `clients/python`. This runs locally too, so the
  script behaves the same everywhere. `clients/python/coverage/` is already ignored
  (`clients/*/coverage/` in `.gitignore`).
- The house-image job uploads it with the existing `upload_codacy_coverage` command
  (`report: clients/python/coverage/lcov.info`, `prefix: clients/python`), as the Node clients
  do. The `SF:` paths are relative (`src/pidgey_client/...`), so the existing rewrite prefixes
  them.
- `coverage_final` adds `clients_python_checks` to its `requires`.
- Every matrix job still enforces `fail_under = 100` ([Coverage](#coverage)). Only the house job
  uploads.

**Rejected:**

- `coverage xml` (Cobertura): Codacy accepts it, but the existing path rewrite targets LCOV `SF:`
  lines, so it would need a new rewrite.
- Uploading from every matrix job: three partial reports for the same files.

### Workflow placement

**Decision:**

- `clients_python_checks`: `filters: *all_tags`, no `requires` (it runs in parallel with the
  other check jobs), and `matrix.parameters.python_image` with the three [images](#images).
- `clients_integration` and `coverage_final` require it.
- **`release_checks` includes `clients_python_checks`.** The anchor is documented as "every check
  job". It gates the npm releases now and the PyPI release (decided by #282) later:
  `python_release_build` requires `*release_checks`
  ([packaging.md > Releases](packaging.md#trigger-and-job-chain)), and a red Python job
  means a red `main` anyway. An npm release therefore also waits for the Python checks.
- It is not in the `requires` of `build_backend` or `build_frontend`: those deploy jobs do not
  depend on `clients_checks` either.

The Node jobs stay unchanged. Only `clients_integration` (volumes, `requires`), `coverage_final`
(`requires`) and `release_checks` change, and only additively.

### CI edge cases, cost and security

- **Only the newest job fails** on a new Python minor or a new Django: this is the purpose of
  that job, and it blocks the merge like a Node floor failure. The fix is in the client, or the
  tag stays on the previous version while the fix is made.
- **Version-specific branches:** each job enforces 100 % coverage on its own run, so code that
  only runs on one Python must take `# pragma: no cover` with a reason
  ([Coverage](#coverage)), or be avoided.
- **Mypy per Python:** mypy targets the floor through its config
  ([development.md](development.md#type-checker)), so its result does not change with the job's
  interpreter, but each job still runs it.
- **Matrix `requires`:** requiring `clients_python_checks` waits for all three matrix instances,
  as for `clients_checks`.
- **No CircleCI cache** for the virtualenv, like the Node check jobs (they run `yarn install`
  each time). `poetry sync` of a small development group takes seconds.
- **No context and no secret** in `clients_python_checks`. The Codacy token is a project
  variable, as for the existing uploads. Integration tokens stay in the test process
  ([Integration tests](#integration-tests)).
- **Network:** only `poetry sync` reaches PyPI (as `yarn install` reaches the npm registry). The
  tests and the smoke check stay offline.
- **How the CI changes are proven:** `circleci config validate` before pushing, then the
  implementation PR's own pipeline: the three `clients_python_checks` jobs,
  `clients_integration` running both scripts, and the Codacy report listing files under
  `clients/python/`.

**Rejected:** `restore_cache` keyed on `poetry.lock` and the Python version: more config for a
small gain. It can be added later if the job gets slow.
