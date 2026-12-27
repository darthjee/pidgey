# Python client (`pidgey-client`)

The Python library for Pidgey's `/v1` API, the package `pidgey-client` (imported as
`pidgey_client`), in `clients/python/`.

**Status: library core with retries and the Django email backend.** `PidgeyClient`, `PidgeyError`
and `__version__` are built, `send` [retries](#retries) as the spec decides (`max_retries`,
`retry_delay`, `retry_ambiguous` and `total_timeout` across the attempts), and
[`pidgey_client.django`](#django-backend) sends Django's email through a process-wide
[shared client](#shared-client), with the token kept out of Django's reports
([token hygiene](#token-hygiene)). [Integration tests](#integration-tests) prove the library and
the backend against a real Pidgey. The [release scripts](#release-scripts), the `CHANGELOG.md`,
the offline build smoke check and the CircleCI [release jobs](#release-jobs) are built, but the
jobs have never run (the first release is #355), so only the yanked `0.0.0` name placeholder is on
PyPI. The package is at version `0.1.0`, requires Python 3.11 or later, ships a `py.typed` marker
and has no runtime dependencies. Its only extra, `django`, declares `django>=5.2`.

The behaviour is specified in the [Python client spec](../specs/python-client.md). The usage is in
the [Python client guide](../../guides/pidgey-python/README.md); `clients/python/README.md`, the
PyPI long description, holds only the installation, one example and a link to that guide.

## Modules

In `clients/python/src/pidgey_client/`. The public names are the three exported by `__init__.py`
and the two exported by `django/__init__.py`.

| Module | Content |
| --- | --- |
| `__init__.py` | Exports `PidgeyClient`, `PidgeyError` and `__version__`. |
| `_version.py` | The `__version__` literal, kept equal to `pyproject.toml` by a test. |
| `_client.py` | `PidgeyClient` (constructor, `send` with its retry loop and deadlines, `close`, context manager), the `SendResult` type, the classification of failures and the building of `PidgeyError`. |
| `_options.py` | Validation of the options and of the `send` arguments, the `base_url` parsing, the cleartext rule and the JSON request body. |
| `_retry.py` | The retry decision and the backoff delay, as two pure functions mirroring `retry.js` of the Node.js client. |
| `_errors.py` | `PidgeyError`, the client-local codes and the clearing and redaction of the cause chain. |
| `_secret.py` | `_Secret`, the wrapper holding the token and its redaction forms. It is private, but `django/_settings.py` and `django/_cache.py` import it too. |
| `_pool.py` | The lock-protected, fork-safe pool of idle connections and the stale-connection check. |
| `_transport.py` | One attempt over `http.client`: connecting, the phases, the deadline and the response cap. It never raises `PidgeyError`. |
| `_types_v1.py` | `TypedDict` types generated from `source/openapi/v1.json`, committed and never edited by hand. |
| `django/__init__.py` | Exports `EmailBackend` and `UnsupportedMessageError`. Without Django, importing it raises `ImportError` with the install hint. `pidgey_client` never imports it. |
| `django/_settings.py` | The `PIDGEY_*` settings, the resolution of the keyword overrides and `_client_for`, which finds or builds the shared client and raises `ImproperlyConfigured`. |
| `django/_cache.py` | The process-wide, fork-safe LRU [cache of clients](#shared-client) and `token_digest`. |
| `django/_mapping.py` | `UnsupportedMessageError`, `Send` (the arguments of one request) and `plan_batch`, which checks a whole batch and maps it to requests. |
| `django/_backend.py` | `EmailBackend`: sending, `fail_silently` and the logging. |

## As-built details

Facts of the built client beyond the spec:

- `base_url` must be visible ASCII.
- A leading byte order mark in a response is ignored.
- The name resolution is not bounded by `timeout` or `total_timeout`.
- The token is also redacted from the messages of the cause chain, because `http.client` can quote
  what a server answered (a bad status line).

### Integration selector

`send` takes an optional keyword argument, `integration`, sent as the request body field of the
same name ([request selector](../api/endpoints/sending.md#request-selector)).

- `None`, the default, omits the field: the request is byte-identical to one without the
  argument.
- A value that is not a `str` raises `PidgeyError` `CLIENT_CONFIGURATION`, and nothing is sent.
- A `str` is never trimmed, lowercased or dropped: `""` is sent, and the API refuses it
  (`400 VALIDATION_FAILED`).
- There is no constructor default and no environment variable.
- `422 UNKNOWN_INTEGRATION` raises `PidgeyError` with that `code` and `possibly_sent=False`, and
  is never retried, whatever the options. Retries of other failures repeat the same body,
  selector included.
- Reusing an `idempotency_key` with another selector, or adding or removing it, answers
  `422 IDEMPOTENCY_KEY_REUSED`.
- **Minimum server version: Pidgey 0.7.0.** An older server (or one rolled back below it)
  silently ignores the field and sends through the token's lowest-id usable integration. The
  client does not detect or refuse older servers.

The [Django backend](#integration-selector-of-the-backend) takes the same selector.
### Client identification

Every request carries `User-Agent: pidgey-client-python/<version>`. The server reads it and logs
the library as `python` with that version in its
[send-request line](../api/endpoints/sending.md#send-request-log-line), for diagnostics only.

> Folded from spec `docs/agents/specs/client-version-logging.md` by #404.

### Retries

`send` makes at most `max_retries + 1` attempts (3 by default), all with the same body bytes and
`Idempotency-Key`. Which failures are retried follows the
[decision order of the spec](../specs/python-client/errors-and-retry.md#retry-policy-and-idempotency-key):
by default only transient failures that delivered nothing, and with `retry_ambiguous` also the
transient ones that may have delivered. The wait before retry *n* (1-based) is
`min(retry_delay * 2**(n-1), 8.0)` seconds, through `time.sleep`, with no jitter. No state of the
loop is kept on the client, so sharing it across threads is unaffected.

Deadlines:

- Each attempt has its own `timeout` deadline, cut to the `total_timeout` deadline of the call when
  that is sooner. The first attempt is always made.
- No wait starts when the time left of `total_timeout` is less than **or equal to** the delay: the
  attempt after it would have no time.
- No retry starts when no time is left after the wait (an oversleep, or a `retry_delay` of `0`).

Outcome:

- The error raised is always the **last** attempt's, whether it is not retryable, the retries ran
  out or `total_timeout` stopped the loop.
- Its `possibly_sent` is `True` if **any** attempt may have delivered the message.
- Its `__cause__` is that of the last attempt. Earlier errors and causes are dropped, not chained.

Where the code differs from the letter of Node's `retry.js` or of the spec, with no difference in
behaviour from the spec:

- The backoff bounds `retry_delay` to 8 s and the exponent to 64 **before** the product, so no
  accepted option (a huge `max_retries` or `retry_delay`) raises `OverflowError`; Node gets
  `Infinity` and caps it.

## Django backend

The behaviour (settings, message mapping, address rule, refusals, sending, logging) is in the
[Django backend spec](../specs/python-client/django.md). As built, beyond it:

### Integration selector of the backend

`EmailBackend` takes `integration` as a keyword argument only:
`get_connection(integration="billing")`, passed as `connection=`, or the `OPTIONS` of a `MAILERS`
entry on Django 6.1.

- There is **no `PIDGEY_INTEGRATION` setting**, and no per-message selector.
- It is passed to every `send` of the backend instance, every recipient of the fan-out included.
  `None` sends no field.
- A value that is not a `str` raises `ImproperlyConfigured` when the backend is built, even with
  `fail_silently=True`.
- It is an argument of each `send`, not a client option, so it is not part of the
  [cache key](#shared-client): backends that differ only by selector share one client and its
  connections.
- With `fail_silently=True`, an `UNKNOWN_INTEGRATION` failure is logged like any other. The slug
  is not logged.
- The [minimum server version](#integration-selector) is that of the library.

### Shared client

Django builds a backend per `send_mail`, so a client per backend would pay a new connection for
every email. Instead, backends that resolve the same options and token share one `PidgeyClient`
per process, and its connections are reused across `send_mail` calls and backend instances.
`send_messages` does not close them, `open()` returns `False` and `close()` does nothing.

**Cache.** An LRU of 8 clients, in `django/_cache.py`:

- A backend finds or builds its client when it is constructed. A hit becomes the most recently
  used entry.
- A missing client is built outside the lock and then added only if its key is still absent. When
  another thread added one meanwhile, that one is used and the redundant client is closed.
- Adding a ninth entry evicts the least recently used one and closes its client. A backend that
  still holds it can go on sending, since a closed client stays usable.
- Evicted and redundant clients are closed outside the lock, so closing a socket never stalls
  other threads.
- A refused configuration never creates an entry: each later backend raises
  `ImproperlyConfigured` again. An unhashable option value is a miss, then refused the same way.
- Fork safety: in a new process (another PID) the cache is replaced, lock included, before any
  lock is taken. The inherited clients are dropped without `close()`, so the parent's connections
  are left alone and a lock held at the fork cannot deadlock the child.

**Key.** Every resolved option as a `(type, value)` pair, in a fixed order, then a digest of the
token. An absent setting has its own marker.

- The type is there because `True`, `1` and `1.0` are equal in Python: with bare values, a value
  the constructor refuses could find the client of an accepted one.
- The digest is `HMAC-SHA-256(salt, token)`, with a random salt per process. It keeps the raw
  token out of the keys; it is not a secrecy control.
- The token digested is the stripped one held in the library's `_Secret` wrapper, which is what
  `token_digest` takes, so a padded and an unpadded form of a token share a client.
- `token_digest` never raises. A value that is not a `str` is held, and digested, as `""`; a token
  with a surrogate, which UTF-8 cannot encode, is digested with `surrogatepass`. Both then reach
  the constructor, which refuses them, so the error is `ImproperlyConfigured` and no error report
  quotes part of the token.

**Equivalent options are not normalised**, on purpose. An absent setting and the same default
written out, `5` and `5.0`, or `base_url` with and without a trailing slash give separate
entries. Each client is correct for its options, so the only cost is a slot of the cache.

### Token hygiene

- `_client_for`, in `django/_settings.py`, is the only reader of `settings.PIDGEY_TOKEN`. It reads
  it once per call, straight into a `_Secret`, so the value checked, digested and sent is the
  same one.
- No local variable of `_client_for` names the raw token, so its frame does not show it even with
  `DEBUG=True`. It is also decorated with bare `@sensitive_variables()`, so with `DEBUG` off
  Django's error reports hide all of its local variables.
- The `PIDGEY_TOKEN` setting itself is cleansed by Django's `SafeExceptionReporterFilter`, by its
  name, with no configuration.
- Neither the backend nor a cache key holds the raw token. The cached clients hold it, each in
  its `_Secret` wrapper, and `token_digest` reads it without binding it to a name. `repr(backend)`
  shows no option values.

### Settings and constructor

- `PIDGEY_BASE_URL` and `PIDGEY_TOKEN` count as missing when absent, `None` or `""`.
- A keyword override wins only when it is not `None`. A setting present as `None` is passed to the
  library, which accepts it for `total_timeout` and refuses it for `timeout`.
- Besides the overrides, the constructor takes `username` and `password` (only `None`, which
  Django 5.2's `send_mail` always passes; a value is a `TypeError`), and `alias` and
  `_ignore_unknown_kwargs` (what Django 6.1 passes for a `MAILERS` entry). It takes no `token`
  and no `**kwargs`.
- It sets `self.fail_silently` itself.

### Mapping and logging

- `bytes`, `bytearray` and `memoryview` bodies are decoded as UTF-8; invalid UTF-8 is refused.
- A message without recipients is still checked.
- The logged indexes are 0-based, and the recipient's is its position after deduplication.
- No traceback or error message is logged. An error `code` that does not match `[A-Z0-9_]{1,64}`
  is logged as `unrecognized`.

### Tests

In `clients/python/tests/unit/django/`, with Django configured once by its `conftest.py`, with an
example `SECRET_KEY` (Django's safe-settings report refuses an empty one). An autouse fixture
there gives each test an empty client cache. The `MAILERS` test is skipped below Django 6.1, and
the test that really forks runs on POSIX only. The lazy import is tested in
`tests/unit/test_django_import.py`, which needs no configured Django.

## Checks

`clients/scripts/python_checks.sh` is the single entry point of the checks. It takes no argument,
can be called from any working directory and runs, from `clients/python/`, stopping at the first
failure:

1. `poetry check --lock`, which fails on a stale `poetry.lock`;
2. `poetry sync`;
3. the ruff format check, then the ruff lint;
4. mypy in strict mode over the sources and the tests (the type annotations of the test functions
   are optional);
5. the unit tests with pytest under coverage, which must reach **100 %** of lines and branches
   (the [integration tests](#integration-tests) are not collected, but are linted and type-checked);
6. an LCOV report, written to `clients/python/coverage/lcov.info`;
7. the changelog heading: `clients/python/CHANGELOG.md` must have a `## X.Y.Z` heading (alone or
   followed by a space and more text) for the current `pyproject.toml` version, so a version bump
   adds its heading in the same change;
8. the build smoke check, `clients/scripts/python_smoke_test.sh`
   ([below](#build-smoke-check));
9. the [release script tests](#release-script-tests),
   `clients/scripts/test/python_release_scripts_test.sh`, offline;
10. the [status script tests](#release-script-tests),
    `clients/scripts/test/python_release_status_test.sh`, offline.

The checks publish nothing and need no git checkout. No source file is rewritten. The tools are
pinned by `poetry.lock` and configured in `clients/python/pyproject.toml`. Besides the lint, type,
test and coverage tools, the development dependencies are:

| Dependency | Use |
| --- | --- |
| `datamodel-code-generator` | Generates `_types_v1.py`; the contract test regenerates it and fails when the committed module differs. |
| `django` | The Django backend and its tests: `==5.2.20` below Python 3.12, `==6.1.4` from 3.12. |
| `django-stubs` | Types `pidgey_client.django` for mypy, without the mypy plugin: `==5.2.9` below Python 3.12, `==6.1.3` from 3.12. |
| `jsonschema` | The contract test validates request bodies and response fixtures against the OpenAPI document. |
| `poetry-core` | The build backend, within the `[build-system]` range: the smoke check builds a wheel from the sdist without build isolation, so with no package index. |
| `trustme` | Throwaway certificates for the TLS tests against the local server. |

Both `make clients-python-checks` (which `make tests` also runs) and the CircleCI job
`clients_python_checks` call this script:

- `make clients-python-checks` runs it in the `clients_python` compose service, on Python 3.12
  ([docker/compose.md](../docker/compose.md)).
- `clients_python_checks` runs it on Python 3.11, 3.12 and 3.15, then fails if the working tree
  changed. The Codacy coverage upload is done by the 3.12 job only.

### Build smoke check

It takes no argument, needs no network and no git checkout (nothing it builds is published) and
works in temporary folders. It builds the sdist and the wheel and checks:

- their members against the [expected-file lists](#package-contents);
- the wheel, installed offline **with** its dependencies into a clean virtualenv: any runtime
  dependency would fail the install. `pidgey_client` imports, `__version__` matches the installed
  metadata, `django` is not imported, and `import pidgey_client.django` raises `ImportError` with
  the install hint;
- the sdist: a wheel built from it offline has the same members as the built one, and installs and
  imports in a second clean virtualenv;
- the wheel metadata: the `django` extra declaring `django>=5.2`, and no unconditional
  dependency.

## Package contents

The wheel and the sdist must hold exactly the files the committed lists name.
`clients/python/wheel-files.txt` and `clients/python/sdist-files.txt` hold one member path per
line, sorted with `LC_ALL=C sort`, with no blank lines. The paths are normalised, so a version bump
needs no list change:

- `pidgey_client-<version>` inside a path is written `pidgey_client-VERSION`
  (`pidgey_client-VERSION.dist-info/METADATA`);
- the sdist's leading `pidgey_client-<version>/` folder is stripped.

Both lists include the `py.typed` marker. The smoke check compares them, and so does the
[release build](#release-scripts); any file added or missing fails and prints the diff. Why: a
build configuration alone does not stop a file from slipping into a package unnoticed, such as a
secret or a test.

When the package legitimately gains or loses a file, regenerate both lists from `clients/python/`
and review the diff by hand. With no tooling on the host, run them in a shell of the service
(`docker compose run --rm clients_python bash`, then `cd clients/python`):

```sh
out="$(mktemp -d)" && poetry build -o "$out"
python3 -c 'import re,sys,zipfile; print("\n".join(re.sub(r"pidgey_client-\d+\.\d+\.\d+", "pidgey_client-VERSION", n) for n in zipfile.ZipFile(sys.argv[1]).namelist()))' "$out"/*.whl | LC_ALL=C sort > wheel-files.txt
python3 -c 'import re,sys,tarfile; print("\n".join(re.sub(r"pidgey_client-\d+\.\d+\.\d+", "pidgey_client-VERSION", n.split("/", 1)[1]) for n in tarfile.open(sys.argv[1]).getnames()))' "$out"/*.tar.gz | LC_ALL=C sort > sdist-files.txt
rm -rf "$out"
```

If an unexpected file appears, narrow the package contents instead of accepting it in the list.

## Release scripts

In `clients/scripts/`. The build and publish scripts are the bodies of the CircleCI
[release jobs](#release-jobs), and also run locally; the [status script](#release-status) is run
by hand only. The reasons behind the chain are in the
[release spec](../specs/python-client/packaging.md#releases). A release tag is
`pidgey-client-python-vX.Y.Z`, with no pre-, post- or dev-release.

| Script | Does |
| --- | --- |
| `python_release_build.sh <tag> <out_dir>` | Checks that the tag version equals the `pyproject.toml` one and has a changelog heading, builds with `SOURCE_DATE_EPOCH` set to the [`HEAD` commit time](#commit-time) (so a rebuild gives the same bytes), runs `twine check --strict`, the [expected-file lists](#package-contents) and the [smoke check](#build-smoke-check), then writes exactly one wheel and one sdist into `<out_dir>`, which must be missing or empty. |
| `python_release_publish.sh [--dry-run] --index testpypi\|pypi <tag> <dist_dir>` | Publishes the files of `<dist_dir>` to one index, as below. |
| `python_release_status.sh <tag>` | Reports [where a release attempt stands](#release-status). It only reads. |
| `python_release_lib.sh` | Sourced, never run: the tag, version, changelog, commit time, build and file-list checks, and the comparison of the files an index serves with local ones, shared by the publish and status scripts. |
| `test/python_release_scripts_test.sh` | The [release script tests](#release-script-tests) of the build and publish scripts. |
| `test/python_release_status_test.sh` | The [tests](#release-script-tests) of the status script. |

`twine` comes from the optional `release` dependency group, which a plain `poetry sync` does not
install, and is called as found on `PATH`. The build needs the development group too, for the
smoke check's `poetry-core`; the publish needs only `release`. The builds themselves use the
`poetry-core` bundled with Poetry, not the locked one
([why it matters](../specs/python-client/packaging.md#trigger-and-job-chain)). Locally, from
`clients/python/`:

```sh
poetry sync --with release
poetry run ../scripts/python_release_build.sh <tag> <out_dir>

poetry sync --only release
poetry run ../scripts/python_release_publish.sh --dry-run --index testpypi <tag> <dist_dir>
```

### Release jobs

Pushing a `pidgey-client-python-vX.Y.Z` tag runs, after every check job,
`python_release_build`, then `python_publish_testpypi`, then `python_publish_pypi`. The build job
has no context; each publish job uses only the context of its index (`pidgey-testpypi` or
`pidgey-pypi`). The jobs, their executor and their installs are described in
[PyPI publish chain](../deployment/pipeline.md#pypi-publish-chain).

They have never run: no such tag has been pushed, and the two contexts and their tokens do not
exist yet. The first release is #355.

### Commit time

The release build and the publish rebuild need a git checkout: `SOURCE_DATE_EPOCH` is the `HEAD`
commit time, and any `SOURCE_DATE_EPOCH` of the environment is replaced.
`PYTHON_RELEASE_SOURCE_DATE_EPOCH` stands in only where git cannot give a commit time, as in the
`clients_python` compose service, which has no git. It prints a warning, and is refused when git
answers or when `CIRCLECI` is set.

### Publishing

**Tokens.** `--index testpypi` uses `TESTPYPI_API_TOKEN` and `--index pypi` uses `PYPI_API_TOKEN`.
The script fails if the other index's variable is set to any value, even empty, dry run included;
outside a dry run it also fails if its own is unset or empty. The token reaches only `twine`, in
its environment (`TWINE_USERNAME=__token__`, `TWINE_PASSWORD`).

The publish script, in order:

1. The tag and version gates, and `<dist_dir>` holding exactly the expected wheel and sdist.
2. A rebuild from the checkout ([git needed](#commit-time)), which must be byte-identical to
   `<dist_dir>`.
3. The files the index already serves for the version are compared with `<dist_dir>`, by name and
   `sha256` ([partial-upload rule](../specs/python-client/packaging.md#partial-upload-rule)): all
   served and equal means nothing is uploaded or waited for, and the run succeeds, on TestPyPI
   outside a dry run only if step 6 passes; a different digest, a served file that `<dist_dir>`
   lacks or an unexpected answer fails; otherwise the missing files are to be uploaded.
4. With `--dry-run`, it stops here: no token is needed, and nothing is uploaded, waited for or
   installed.
5. `twine upload --skip-existing`, then a wait until the index serves every file with its digest,
   polled every 10 s for at most 300 s (`PYTHON_RELEASE_WAIT_INTERVAL`,
   `PYTHON_RELEASE_WAIT_TIMEOUT`).
6. On TestPyPI only, the [install check](../specs/python-client/packaging.md#install-check): the
   version is installed from there into a clean virtualenv, pinned to the `sha256` of the rebuilt
   wheel (`--require-hashes`, `--no-deps`), and imported, with `python3 -I`. It also runs when
   step 3 found everything served, so that a rerun after a failed install or a wait timeout does
   not pass unchecked. Its retries have the same interval and bound as the wait.

### Release status

`python_release_status.sh <tag>` shows where a release attempt stands, for example before rerunning
a failed publish ([runbook](../deployment/operations.md#release-the-python-client)). It only reads:
nothing is retried, uploaded, fixed, fetched or checked out. From `clients/python/`, on the
checked-out tag:

```sh
poetry run ../scripts/python_release_status.sh pidgey-client-python-vX.Y.Z
```

The report, on stdout, ends with `Result: clean`, `not clean` or `undetermined`:

| Section | Reports |
| --- | --- |
| Tag | Whether the tag is on `origin`, and on which commit. |
| CI | The newest state and URL of `python_release_build`, `python_publish_testpypi` and `python_publish_pypi`, or `not reported`. Skipped when the tag is not on `origin`. |
| Digests | Whether the served files are compared with a local build of the tag and, if not, why. |
| TestPyPI, PyPI | The wheel and the sdist: `matches`, `differs`, `missing` or `not checked`. Any other served file is `unexpected`. |

A section that cannot be read says `unknown`, and the others are still reported.

**Digests.** The local build is made as the publish rebuild is, and only when `HEAD` is the tag
commit and `clients/python` has no change. A toolchain other than the one of the CI image can
change the bytes, so when a file `differs` the report gives the local Poetry version and says so.

**Requirements.** `git`, `curl`, `python3`, and Poetry for the digests; neither `twine` nor `gh`.
It reads no token (the token variables are unset before anything else runs): the sources are
`git ls-remote origin`, the public GitHub commit statuses API and the JSON API of the two indexes,
all but the first unauthenticated. The GitHub rate limit for unauthenticated requests can leave the
CI section `unknown`.

| Exit | Meaning |
| --- | --- |
| `0` | Clean: the tag is on `origin`, the three jobs succeeded and both indexes serve both files with matching digests. |
| `1` | The report is complete and the state is not clean, a tag absent from `origin` included. |
| `2` | Usage error, or something could not be determined, a served file whose digest is not checked included. Takes precedence over `1`. |

### Release script tests

`test/python_release_scripts_test.sh` needs no argument and no network, and publishes nothing. It
needs the development dependencies, because its builds are real. It puts stubs first on `PATH`:

- `twine` is faked, and `curl` answers from the fixtures of each scenario;
- `python3 -I -m venv` makes a fake virtualenv whose `pip` and `python` only record their calls,
  so the install check installs nothing;
- `env`, `poetry`, `dirname`, `mktemp`, `cmp`, `sleep`, `rm` and `find` record their calls and run
  the real command.

The records are how every scenario asserts that the token is never printed or put on a command
line, and is in the environment of `twine upload` only. git is never stubbed there; where it cannot
give a commit time, the tests set `PYTHON_RELEASE_SOURCE_DATE_EPOCH`.

`test/python_release_status_test.sh`, for the status script, has the same needs and also makes
real builds, but fakes `git` as well as `curl`: the tag, `HEAD`, the tree state and the commit
time come from each scenario. `twine` and `gh` are stubs that fail, and every scenario asserts
that neither is called, that only reading git subcommands and GET requests are made, and that no
token is printed or reaches any command.

## Integration tests

In `clients/python/tests/integration/`, against the real Pidgey of the client integration stack,
with delivery asserted through Mailpit's HTTP API
([clients.md](../clients.md#integration)). They never count for coverage, and a plain
`poetry run pytest` does not collect them.

| Case | Expected |
| --- | --- |
| `send` | Not a replay, and exactly one message with the run's unique subject, to the recipient. |
| Same `Idempotency-Key` and body again | `replayed` is true and there is still one message. |
| Same key, different body | `422 IDEMPOTENCY_KEY_REUSED`. |
| Token of an organization with no SMTP connection | `409 NO_SMTP_CONNECTION`, `possibly_sent` false. |
| Revoked token | `401 UNAUTHORIZED`. |
| Django `send_mail` through `pidgey_client.django.EmailBackend` | Returns `1`, and the message reaches Mailpit. |
| `send` with `integration="billing"`, not the lowest id | The message is delivered from the `billing` connection's `fromAddress`. |
| `send` with an unknown integration slug | `422 UNKNOWN_INTEGRATION`, `possibly_sent` false. |

`409 IDEMPOTENCY_KEY_IN_USE` is not covered (it needs a send still in flight). The clients are
built with `allow_insecure_http=True` and no retries.

**Seed.** The test process itself creates two fresh organizations per run through the admin JSON
API: one with an active Mailpit connection, a `send` token and a revoked one, and one with a
`send` token and no SMTP connection. The first one also has a second integration, `billing`, with
its own active Mailpit connection and `fromAddress`, and a token linked to both it and `default`.
The tokens stay in the memory of that process: no token file,
no environment variable, nothing printed. A failed seed request reports the method, path and
status with the error code, or why it could not be sent, without a traceback.

**Runner.** `clients/scripts/python_integration.sh` waits (at most 60 s each) for Pidgey and
Mailpit to answer, runs `poetry sync`, and runs the tests with a 60 s timeout per test. It takes
no argument and can be called from any working directory. `make clients-integration`, and so
`make tests` and the CircleCI job `clients_integration`, run it in the `clients_python` service
after the Node.js run.

**Skip or required.** The tests read `PIDGEY_INTEGRATION_URL` and `PIDGEY_INTEGRATION_MAILPIT_URL`,
which the script defaults to `http://integration_app` and `http://mailpit-plain:9025`. With either
unset and `PIDGEY_INTEGRATION` not `required`, every case is skipped. The script sets
`PIDGEY_INTEGRATION=required`, so a missing variable fails the run, naming it and never a value.

## Commands

No tooling is needed on the host. To regenerate the lock:

```bash
docker compose run --rm clients_python sh -c "cd clients/python && poetry lock"
```

To regenerate `_types_v1.py`, in the same change set as a change to `source/openapi/v1.json` (the
arguments are `GENERATOR_ARGUMENTS` of `tests/unit/test_contract.py`; keep them identical):

```bash
docker compose run --rm clients_python sh -c "cd clients/python && poetry run python -m datamodel_code_generator --input ../../source/openapi/v1.json --input-file-type openapi --output-model-type typing.TypedDict --formatters ruff-check ruff-format --disable-timestamp --target-python-version 3.11 --output src/pidgey_client/_types_v1.py"
```

To fix format and lint findings:

```bash
docker compose run --rm clients_python sh -c "cd clients/python && poetry run ruff format && poetry run ruff check --fix"
```

To run the integration tests of every client, `make clients-integration`. To run only the Python
ones, with the stack already up and prepared (`integration_app` running):

```bash
docker compose run --rm clients_python clients/scripts/python_integration.sh
```
