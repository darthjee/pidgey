# Python Client: Packaging and Release (spec)

Part of the [Python client spec](../python-client.md). Where the Python client lives, what it is
called, which Python versions and dependencies it has, and how it is released.

The model is the Node.js clients, described as built in [clients.md](../../clients.md) (their
[Stack](../../clients.md#stack), [Node.js version](../../clients.md#nodejs-version),
[Releases](../../clients.md#releases), [Versioning](../../clients.md#versioning) and
[Supply chain](../../clients.md#supply-chain)).

## Decided

- **Lives in this repository**, in `clients/python/` ([Location](#location)).
- **Named `pidgey-client`** on PyPI, imported as `pidgey_client`
  ([Distribution and import names](#distribution-and-import-names)).
- **Published on PyPI**, the public Python package index, from CircleCI with project-scoped API
  tokens kept in restricted contexts ([Publish mechanism](#publish-mechanism)).
- **Dry run on TestPyPI** before the release on PyPI, on every release
  ([Trigger and job chain](#trigger-and-job-chain)).
- **Released by the tag `pidgey-client-python-vX.Y.Z`** ([Release tag](#release-tag)).
- **Python-specific release scripts**, with their own tests
  ([Release scripts and their tests](#release-scripts-and-their-tests)).
- **A `CHANGELOG.md`** with a heading per version ([Changelog](#changelog)).
- **`0.x` semver**, first release `0.1.0`, published by CI
  ([Versioning and breaking changes](#versioning-and-breaking-changes),
  [First release](#first-release-010)).
- **Yank, never delete** ([Rollback](#rollback)).
- **One distribution** holds the library and the optional Django backend; Django support is an
  optional extra ([django.md](django.md#decided)).
- **Python 3.11 or later**, no upper bound ([Python versions](#python-versions)).
- **Zero runtime dependencies**: the HTTP layer is the standard library's `http.client`
  ([HTTP layer](#http-layer)).
- **One extra**, for Django support ([Extras](#extras)).
- **Built by `poetry-core`**, with a `src/` layout
  ([Build backend and layout](#build-backend-and-layout)).
- **Development dependencies managed by Poetry 2**, with a committed `poetry.lock`
  ([Development dependencies and lock](#development-dependencies-and-lock)).
- **Independent of the backend.** The client consumes the existing API; it needs no backend
  change, and it never calls `GET /v1/openapi.json` at runtime
  ([library.md](library.md#openapi-document)).

## Location and names

The Node packages live in `clients/nodejs/` and `clients/cli/`; [clients.md](../../clients.md#scope)
expected any other client "in its own folder under `clients/`". The unscoped npm name `pidgey`
belongs to an unrelated library ([clients.md](../../clients.md)). PyPI availability, checked on
2026-12-02: `pidgey` is taken on PyPI and TestPyPI by an unrelated library (galaxy dynamics,
`1.0.4`); `pidgey-client` is free on both, in every spelling PyPI normalizes to it.

### Location

**Decision:** in this repository, in `clients/python/`.

- It reuses what the Node clients have: `make tests` as the single check command, the
  `integration_app` stack and the `clients_integration` job, which test against a real Pidgey
  built from the branch's own code ([clients.md](../../clients.md#integration)), the shared
  `clients/scripts/`, and the specs/agents process under `docs/agents/`.
- An independent release cycle needs no separate repository: each package is already released
  on its own, by its own tag ([clients.md](../../clients.md#releases)).
- Consumers (Majora first) depend on it through PyPI, so where the source lives does not affect
  them.
- The folder is named after the runtime, like `clients/nodejs/`. Its owning agent is `python`, named
  after the folder ([agent.md](agent.md)). Inside the folder: `pyproject.toml`, the
  package in a `src/` layout ([Build backend and layout](#build-backend-and-layout)); the
  development environment is decided in [development.md](development.md#development-environment)
  (#278).

**Rejected:** a separate repository (the recommendation of #271's research notes). It duplicates
CI, checks and release scripts, and its integration tests would need a published Pidgey image
instead of the branch's own code: the reason the Docker-executor integration setup was rejected
for the Node clients ([clients.md](../../clients.md#integration)).

### Distribution and import names

**Decision:** distribution `pidgey-client` (the same name as the npm library), import package
`pidgey_client`.

- One name across npm and PyPI for the same role; `pip install pidgey-client` then
  `import pidgey_client` is predictable.
- PyPI normalizes names: `pidgey-client`, `pidgey_client` and `pidgey.client` (in any case) are
  the same project.

**Rejected:**

- `pidgey` as the distribution name: taken on PyPI.
- `pidgey` as the import name (with another distribution name): it collides with the unrelated
  `pidgey` library's import package when both are installed in one environment.
- `pidgey-python`, `pypidgey`: the language in the name is redundant on PyPI. `pidgey-mail`:
  diverges from the npm name.

### Name reservation

**Decision:** reserve the name now with a placeholder `pidgey-client 0.0.0`, uploaded by hand to
**TestPyPI and PyPI**.

- An empty distribution (metadata, and a README saying the real client is coming), built from a
  throwaway local copy, never committed under `clients/python/`.
- Uploaded by the maintainer with an account-wide API token created for this upload only (a
  project-scoped token needs an existing project) and deleted right after. No token is stored in
  CircleCI or committed.
- `0.0.0` is **yanked** on PyPI right after the upload, so `pip install pidgey-client` never
  resolves to it. The first real release ([Releases](#releases), decided by #282) supersedes it.
- With the project existing, project-scoped API tokens can be created before the first real
  release ([Releases](#releases)).

**Why it differs from npm:** the npm `0.0.0` placeholders were dropped because `0.1.0` was
published by hand soon after ([clients.md](../../clients.md#releases)). Here the first PyPI release
waits on several sub-issues (#274 to #283), and a PyPI pending publisher does not stop anyone else
from registering the name: only an upload reserves it.

**Rejected:** claiming the name with the first release (the name stays open for the whole epic);
a pending trusted publisher only (it does not reserve the name).

**Maintainer step** (name reserved on 2026-12-12, #348). It is run by hand, as agents hold no PyPI
credential. The maintainer:

1. Builds the placeholder in a temporary directory, outside the repository, with
   `python -m build`.
2. Uploads it to TestPyPI: `twine upload --repository testpypi dist/*`.
3. Uploads it to PyPI: `twine upload dist/*`.
4. Yanks `0.0.0` on PyPI, in the project's web UI.
5. Deletes the API token.
6. Confirms both projects (PyPI and TestPyPI) are owned by the maintainer's 2FA account.

Done on 2026-12-12 (#348): `0.0.0` uploaded to TestPyPI and PyPI, and yanked on PyPI. Steps 5 and
6 need the maintainer's credentials and have not been confirmed here. The reservation is the first
prerequisite of the [first-release checklist](#first-release-010); the as-built docs follow in
#286.

### Constraints for other sub-issues

These are handed to the owning markers, not decided here:

- **Release tag:** the npm library is released by `pidgey-client-vX.Y.Z` tags, so the Python
  package must not reuse that pattern although its distribution name is the same. Decided by
  #282: `pidgey-client-python-vX.Y.Z` ([Release tag](#release-tag)).
- **Django backend module path** (decided by #277): `pidgey_client.django`, class
  `EmailBackend` ([django.md](django.md#packaging-and-versions)).
- **Checks:** `clients/scripts/checks.sh` loops over the Node packages and stays Node-only; the
  Python checks have their own entry script, run by `make tests` (decided by #278,
  [development.md](development.md#makefile-targets-and-scripts)). Their CI jobs are decided by
  #281 in [testing.md](testing.md#ci).

### Security

- The PyPI and TestPyPI projects are owned by the maintainer's account (PyPI enforces 2FA); any
  co-owner is added explicitly.
- No defensive registration of typo variants: PyPI normalization already covers `-`, `_`, `.` and
  case, and PyPI policy discourages squatting.

## Python versions

The Node clients declare a floor with no upper bound, test the floor and the current version in
CI, and raise the floor when the runtime's major reaches end of life
([clients.md](../../clients.md#nodejs-version)). This section also owns the Python version of the
development image ([development.md](development.md#development-environment)) and of the CI
matrix ([testing.md](testing.md#ci)).

**Decision:** the package declares `requires-python = ">=3.11"`, and its README says "Python 3.11
or later".

- **No upper bound** (no `<4`, no cap): with Poetry, an upper cap on a library propagates to every
  consumer. The trove classifiers list only the tested versions.
- **Why 3.11:** Majora declares `python = "^3.11"`; a `>=3.12` library would make Poetry refuse the
  dependency until Majora changes its constraint. Python 3.10 is end-of-life (October 2026) and
  unsupported.
- Every language feature and standard library API the client may rely on exists on the floor:

  | Feature | Since |
  | --- | --- |
  | `X \| Y` union types, `match` | 3.10 |
  | `dataclass(slots=True, kw_only=True)` | 3.10 |
  | `typing.Self`, `ExceptionGroup`, `BaseException.add_note` | 3.11 |

  Not usable while the floor is 3.11: the `type` statement and PEP 695 generic syntax,
  `typing.override`, PEP 701 f-strings and `itertools.batched` (all 3.12). The linter and type
  checker target the floor ([development.md](development.md#lint-and-types), #280).
- **Images (house version).** The house version is 3.12, from `darthjee/python:0.2.0`
  (development) and `darthjee/circleci_python:0.2.0` (CI), both running 3.12.16; Majora's
  `darthjee/django` images run 3.12 too, and the client's development image is one of them,
  `darthjee/django:0.2.0` ([development.md](development.md#image)). The house version follows
  those images when they move, and is never below the floor. The client's CI images are decided
  by #281 in [testing.md](testing.md#images); its house-version job runs
  `darthjee/circleci_django:0.2.0`, the CI counterpart of its development image.
- **CI matrix.** The floor (3.11), the house version (3.12) and the newest stable minor (3.15,
  the newest as of 2026-12-02), on the exact image tags of [testing.md](testing.md#images);
  versions that coincide collapse into one job. Each job runs the full Python checks; integration tests and the coverage upload run on
  the house version only.
- **Why it differs from Node** (floor and current only): Python minors remove deprecated APIs
  every year, and the floor and newest jobs also exercise both Django lines (5.2 LTS on 3.11, 6.x
  on 3.15).
- **Raising the floor:** at the latest when the floor reaches end-of-life (3.11: October 2027), it
  moves to the next minor, provided the house images run that minor or a newer one. A floor raise
  is breaking (versioning rules decided by #282, in
  [Releases](#versioning-and-breaking-changes)). Moving the house version or the
  newest tested minor is not breaking.

**Rejected:**

- `>=3.12`: it matches every house image, but Poetry refuses to resolve it against Majora's
  `^3.11`.
- `>=3.10`: end-of-life.
- `<4`, or a cap at the newest tested minor: the cap propagates to every consumer.
- One CI job per supported minor: more cost for little extra signal.
- Floor and current only in CI: the newer minors, which most consumers run, would be untested.

## Dependencies

The Node library has zero runtime dependencies ([clients.md](../../clients.md#stack)). The first
Python version is synchronous, and an async API is a non-goal for now: the HTTP layer chosen here
must not block adding one later ([library.md](library.md#decided)).

### HTTP layer

**Decision:** the standard library's **`http.client`** (`HTTPSConnection` / `HTTPConnection`),
with `json` and `ssl` from the standard library. **Zero runtime dependencies**, as the Node
library ([clients.md](../../clients.md#stack)).

Checked against the behaviour the client needs:

| Need | How `http.client` covers it |
| --- | --- |
| No redirect following | `http.client` never follows redirects: a 3xx is an ordinary response, which the client turns into an error ([library.md](library.md#timeouts-and-redirects)). The `POST` is never replayed and the token goes to no other host. |
| Timeouts | `timeout` on the connection bounds the connect and every socket operation. A per-attempt deadline is enforced by resetting the socket timeout to the time remaining before each phase (send, response headers, body read) **and before every `recv` of the body loop**, so a slow-drip response cannot restart the timeout at each chunk (the body is small and capped at 64 KiB, [library.md](library.md#response-body-cap)). Values and defaults are in [library.md](library.md#timeouts-and-redirects). |
| Sent vs. not sent | The phases are separate calls: `connect()` (DNS, TCP, TLS handshake), `request()` (writes the request), `getresponse()` / `read()`. A failure in `connect()` (`socket.gaierror`, `ConnectionRefusedError`, a connect timeout, `ssl.SSLCertVerificationError`, other `ssl.SSLError` during the handshake) proves nothing was sent. A failure from `request()` on is ambiguous. This is more precise than the Node client's cause-code heuristic; the full rule is in [errors-and-retry.md](errors-and-retry.md#failure-classification). |
| TLS | `ssl.create_default_context()`: certificate and hostname verification on, the system trust store. |
| Connection reuse | Keep-alive on kept `HTTPSConnection`s; one is not thread-safe, so each client keeps a small lock-protected pool of idle connections, and a connection is used by one thread at a time (decided by #283, [library.md](library.md#connection-reuse-and-thread-safety)). |
| Async later | Not blocked: the transport is one internal module behind the request building and response classification, so an async transport (e.g. `httpx.AsyncClient` behind a future extra) can be added without changing the sync API. |

Rule: **the core library has no runtime dependency**. Adding one later is a decision recorded in
the as-built docs, with its reason.

**Rejected:**

- `urllib.request`: it follows redirects by default (and its redirect handler turns a `POST` into
  a `GET`), so a custom handler is needed; it wraps every failure in `URLError`, hiding the phase
  that failed; it reads `HTTP(S)_PROXY` from the environment silently; it opens a new connection
  per request.
- `requests` (`>=2.31,<3`): four transitive packages (`urllib3`, `certifi`, `idna`,
  `charset-normalizer`) that every consumer (Majora first, which has no HTTP client) inherits; no
  async path; `urllib3`'s own retries must be turned off; connect vs. read failures are visible
  only through wrapped `urllib3` exceptions; `Session` is not documented as thread-safe.
- `httpx`: the best fit on paper (granular timeouts and exceptions, a thread-safe client, an async
  client), but its dependency tree (`httpcore`, `h11`, `anyio`, `certifi`, `idna`) is what the
  zero-dependency rule avoids, while the async API is a non-goal. It stays the candidate for a
  future async extra.

### Version ranges

**Decision:** with zero runtime dependencies, the only ranges are those of the extra. Rule for
any range the package declares (in an extra, or later in the core): **a floor only, no upper
cap**, for the same reason as `requires-python` ([Python versions](#python-versions): with Poetry,
a cap on a library propagates to every consumer). A cap is added only for a version known to
break the client, and removed when the client supports it.

**Rejected:** caret or `<next-major` caps (e.g. `django>=5.2,<7`): they make consumers' resolvers
refuse new majors the client may already support.

### Extras

**Decision:** exactly **one** extra, for Django support. Installing it pulls in Django; a plain
install pulls in nothing. Decided by #277: the extra is named `django`
(`pip install "pidgey-client[django]"`) and declares `django>=5.2`, a floor only with no cap,
following the [range rule](#version-ranges); the backend is `pidgey_client.django.EmailBackend`
([django.md](django.md#packaging-and-versions)).

**Rejected:**

- Reserving an `[async]` extra now: the async API is a non-goal; an empty extra promises a
  feature that does not exist.
- A `[dev]` or `[test]` extra for development tools: development dependencies live in the
  development tool's groups ([below](#development-dependencies-and-lock)) and are never published
  as installable extras.

### Build backend and layout

**Decision:** **`poetry-core`** (`requires = ["poetry-core>=2.0,<3"]`,
`build-backend = "poetry.core.masonry.api"`), with the metadata in the standard **`[project]`**
table (PEP 621: `name`, `version`, `requires-python`, `dependencies`,
`optional-dependencies`), not in `[tool.poetry]`. The cap on `poetry-core` is a build
requirement, not something consumers inherit.

Layout: `clients/python/pyproject.toml`, the package in **`clients/python/src/pidgey_client/`**
(`src/` layout, so tests import the installed package, not the working tree), the tests outside
`src/`.

It builds an sdist and a pure-Python wheel (`py3-none-any`); installing the wheel runs no code.
The wheel holds `pidgey_client` and its metadata only (no tests, fixtures or lock).

**Rejected:** `hatchling` and `flit-core` (capable, but a second tool next to Poetry when the
development tool already ships `poetry-core`); `setuptools` (more configuration, legacy
defaults); `uv_build` (tied to uv, not chosen below).

### Development dependencies and lock

**Decision:** **Poetry 2** (2.0 or later, for `[project]` support) manages the development
dependencies in a Poetry dependency group, and **`poetry.lock` is committed** in
`clients/python/`.

- **House standard:** Majora and Weave are Poetry projects, the `darthjee/django` and
  `darthjee/circleci_django` images are Poetry-based, and the `cimg/python` images of the CI
  matrix (3.11, 3.15) already ship Poetry.
- **Frozen installs**, the counterpart of the Node `--frozen-lockfile`: the checks install from
  the lock (`poetry sync`, [development.md](development.md#dependencies-and-cache)), and
  `poetry check --lock` fails the checks when `poetry.lock` is stale against `pyproject.toml`.
- `twine` sits in a separate, optional `release` Poetry group, locked in `poetry.lock` and
  installed by the release jobs only, never by a plain install
  ([Releases](#release-scripts-and-their-tests)).
- The lock pins the development tools only; consumers resolve the published metadata, never the
  lock.
- **Test tools** in the group: `pytest`, `coverage`, `pytest-timeout`, `trustme`, `django` and
  `poetry-core` ([testing.md](testing.md#framework-and-tools)). `django` (and `django-stubs`,
  [development.md](development.md#development-dependencies)) are declared with a Python-version
  split ([testing.md](testing.md#django-per-python-version)).

**Rejected:**

- `uv`: fast and standards-based, but no house image or project uses it yet; reconsidered if the
  house images move to it.
- `pipenv` (the tool of `darthjee/python`): built for applications; `Pipfile` duplicates
  `pyproject.toml` and does not describe a distributable package.
- `pip-tools` or plain `pip`: a hand-maintained lock, or none.

### Edge cases

- **Proxies:** `http.client` does not read `HTTP(S)_PROXY`/`NO_PROXY`. Parity with the Node
  client, whose `fetch` does not either; no proxy support in the first version, said in the
  README.
- **Trust store:** the system CA store is used (no `certifi`). On the slim Debian images it comes
  from `ca-certificates`; on a python.org macOS build the consumer must have run its
  "Install Certificates" step. The client accepts no caller `ssl.SSLContext` in the first version;
  a private CA is covered by `SSL_CERT_FILE` / `SSL_CERT_DIR` ([library.md](library.md#surface)).
- **Stale keep-alive connection:** a reused connection closed by the server fails on `request()`
  or `getresponse()`, which the phase rule classifies as ambiguous. To avoid turning an idle close
  into an ambiguous error, the client probes the socket's readability before reusing it and
  reconnects if it is readable; the remaining race stays ambiguous
  ([library.md](library.md#timeouts-and-redirects)). How a connection is kept is decided by #283
  ([library.md](library.md#connection-reuse-and-thread-safety)); the check runs on each
  connection taken from the pool.
- **IPv6 / several addresses:** each resolved address is tried in turn, with only the time
  remaining of the attempt. Accepted and stated in the README: a black-holed first address can use
  up the whole attempt ([library.md](library.md#timeouts-and-redirects)).

### Constraints handed on

These are handed to the owning markers, not decided here:

- **Timeouts, redirects, failures and retries** (decided by #276): the timeout values and
  defaults, a 3xx as an error and the stale keep-alive and several-addresses
  [edge cases](#edge-cases) ([library.md](library.md#timeouts-and-redirects)); verification is
  always on, with no way to turn it off and no caller `ssl.SSLContext`
  ([library.md](library.md#surface)); the error class
  ([errors-and-retry.md](errors-and-retry.md#error-class-and-codes)), the `possibly_sent` rule
  built on the phases above ([errors-and-retry.md](errors-and-retry.md#failure-classification))
  and the retry policy
  ([errors-and-retry.md](errors-and-retry.md#retry-policy-and-idempotency-key)).
- **Django extra** (decided by #277, [Extras](#extras)): `django`, declaring `django>=5.2`
  with no cap; module `pidgey_client.django` ([django.md](django.md#packaging-and-versions)).
- **Development image** (decided by #278): it must provide a pinned Poetry 2, which
  `darthjee/python:0.2.0` (`pipenv`) does not. The stock `darthjee/django:0.2.0` ships Poetry
  2.5.1 and is used as is ([development.md](development.md#image)).
- **Tests** (decided by #279: pytest and a local server built on `http.server` in a thread,
  [testing.md](testing.md#framework-and-tools),
  [testing.md](testing.md#local-test-server)): the HTTP layer adds these required cases, run
  against a real local HTTP server, not mocked HTTP:
  - a 3xx is not followed;
  - a connect failure (refused port) is classified as not sent;
  - a TLS verification failure is classified as not sent;
  - a server that reads the request and drops the connection, or stalls past the timeout, is
    classified as ambiguous;
  - the per-attempt deadline holds against a server that drips its response.
- **Build smoke check** (decided by #279, [testing.md](testing.md#build-smoke-check)):
  `clients/scripts/python_smoke_test.sh` installs the built wheel offline (`--no-index`) into a
  clean environment with no other package and imports `pidgey_client`, which also proves the
  zero-dependency rule; it rebuilds the sdist offline and compares it with the wheel; the two
  committed expected-file lists (`wheel-files.txt`, `sdist-files.txt`), the counterpart of the
  Node pack check, cover what ships. It also runs the Django backend's "without Django" checks: the wheel installed without the extra,
  `django` not imported, and the `ImportError` install hint for `pidgey_client.django`
  ([django.md](django.md#testing)).
- **Locked development tools** (decided by #280): `ruff`, `mypy` and `django-stubs`, pinned
  exactly in the development group
  ([development.md > Lint and types](development.md#lint-and-types)).
- **Releases** (decided by #282, [Releases](#versioning-and-breaking-changes)): adding a
  runtime dependency to the core, raising an extra's floor or renaming or removing an extra is a breaking change; adding an extra is not
  (no released Python package exists yet, so nothing breaks now). The expected-file-list check
  also guards the release.
- **Connection reuse and safety** (decided by #283): a lock-protected pool of idle connections
  per client, dropped after a `fork()`, the 64 KiB response body cap and token hiding
  ([library.md](library.md#performance-and-security)).

### Security and performance

- **Supply chain:** no runtime dependency, so nothing transitive to audit or pin for consumers;
  the build backend is the only build-time dependency.
- **TLS:** verification is never off by default.
- **Performance:** one small request per email; the `http.client` overhead is negligible next to
  the SMTP round trip.

## Releases

The Node packages are released by tag from CircleCI with npm trusted publishing, no stored
credential, a pack check, a changelog gate and `0.x` semver rules
([clients.md](../../clients.md#releases)). The Python client follows the same gate chain, with
one difference: PyPI Trusted Publishing does not support CircleCI, so the publish step uses
project-scoped API tokens.

A floor raise is a breaking change ([Python versions](#python-versions)).

### Publish mechanism

**Decision:** project-scoped **API tokens** used from **CircleCI**, one for TestPyPI and one for
PyPI. Each token is kept in its own restricted CircleCI context (`pidgey-testpypi`,
`pidgey-pypi`), and only the tag-only publish job of that index uses the context.

- One CI system and the same gate chain as npm: tag gate, build, expected-file check, byte check,
  publish.
- The tokens are **project-scoped** to `pidgey-client`, which is possible because the
  [placeholder](#name-reservation) creates the project. The contexts are restricted to the
  maintainer and to tag pipelines. No token is committed or available to a pull request.
- The variables are `TESTPYPI_API_TOKEN` (context `pidgey-testpypi`, used by
  `--index testpypi`) and `PYPI_API_TOKEN` (context `pidgey-pypi`, used by `--index pypi`).
- The PyPI token is never in the TestPyPI job, and the reverse. The publish script reads only the
  selected index's variable:
  - it fails if the other index's variable is set to any value, the empty string included, dry
    run included;
  - outside a dry run it fails if the selected one is unset or empty;
  - the token reaches `twine` only as `TWINE_USERNAME=__token__` and `TWINE_PASSWORD` in the
    environment.
- Tokens are rotated by hand; the runbook covers rotation and revocation
  ([Docs updated later](#docs-updated-later)).
- **Known gap:** no PEP 740 attestations, the same as the npm packages, which have no provenance.
  It is recorded in `known-gaps.md` and closes when PyPI accepts CircleCI identities. A
  long-lived token is the price of keeping one CI system.

**Rejected:**

- PyPI Trusted Publishing from CircleCI: not supported (docs.pypi.org, read 2026-12-03). Its
  providers are GitHub Actions, GitLab CI/CD (gitlab.com only), Google Cloud and ActiveState.
- A GitHub Actions publish workflow (Trusted Publishing plus attestations): a second CI system
  that splits the release gate; rejected for the npm packages for the same reason (#223, #266).
- Manual `twine` uploads for every release: no automated gate, and artifacts built on a laptop.
  Kept as the emergency path.
- A human approval job: the npm chain has none, and the context restriction is the gate.

### Release tag

**Decision:** `pidgey-client-python-vX.Y.Z`, tag filter
`/^pidgey-client-python-v\d+\.\d+\.\d+$/`.

- It matches none of the existing filters: not the npm `client_tags` (`^pidgey-client-v…`) or
  `cli_tags` (`^pidgey-cli-v…`), not the deploy filter `deploy_tags` (`^\d+\.\d+\.\d+$`), and
  not `RELEASE_TAG_PATTERN` in `release_lib.sh`, which expects `v` right after `client-`.
- It follows the `<distribution name>-v<version>` convention, with the runtime added to tell it
  apart from the npm library of the same name.
- Versions are plain `X.Y.Z` only: no PEP 440 pre-, post- or dev-releases on `0.x`, the same as
  npm.

**Rejected:** `pidgey-client-py-vX.Y.Z` (abbreviated), `python-client-vX.Y.Z` (breaks the
`<distribution>-v` convention), and a shared tag with the npm library (the two release
independently).

### Trigger and job chain

**Decision:** three tag-only jobs (`branches: ignore: /.*/`), in this order:

1. `python_release_build`, with no context and `requires: *release_checks` (the existing anchor,
   which includes `clients_python_checks` and `clients_integration`,
   [testing.md](testing.md#ci)). It runs:
   - the tag/version gate (tag version = the `[project] version` in `pyproject.toml`);
   - the changelog gate ([Changelog](#changelog));
   - the build of the sdist and wheel, with `SOURCE_DATE_EPOCH` set to the commit time;
   - `twine check`, the expected-file lists and the build smoke check
     ([testing.md](testing.md#build-smoke-check), #279);
   - the persist of `dist/` to the workspace.
2. `python_publish_testpypi`, with context `pidgey-testpypi`. It rebuilds a reference from the
   checkout and requires byte-identical artifacts. Then it applies the
   [partial-upload rule](#partial-upload-rule) to TestPyPI: a failure ends the job, and when files
   are missing it uploads them and waits until TestPyPI serves them. In both successful cases,
   **also when everything is already served and nothing is uploaded or waited for**, it then runs
   the [install check](#install-check), and succeeds only if that passes.
3. `python_publish_pypi`, with context `pidgey-pypi`. It requires the TestPyPI job and runs the
   same byte check. Then it applies the same rule to PyPI: when files are missing it uploads them
   and waits until PyPI serves them. It has no install check.

- TestPyPI runs **on every release**, as [Decided](#decided) already says ("dry run before the
  release on PyPI"); it is not a one-off rehearsal.
- A rerun after a successful upload uploads nothing: the "already served" check ends the upload
  part. On PyPI the job succeeds there, like the npm jobs. On TestPyPI it succeeds only if the
  install check passes too. A rerun after a partial upload completes it.
- **Why the install check runs again** (architect decision, #353 security review): the files are
  uploaded before they are checked, so a job that failed in the install check, or timed out
  waiting for the index, can find everything served on a rerun. A rerun that stopped there would
  pass unchecked and let the PyPI job publish an unverified release.
- **Why the byte check:** the build job runs third-party code (the build backend) without a
  secret, while the publish jobs hold one. In the publish jobs the rebuild runs with the token
  removed from its environment.
- **Build tools of the rebuild:** `poetry build` uses the `poetry-core` bundled with the executor
  image's Poetry, **not** the one in `poetry.lock`; in the publish jobs only `twine` comes from
  the lock. The lock pins `poetry-core` 2.5.0 for the smoke check, the version the current images
  bundle, but nothing enforces the match. A bundled `poetry-core` outside the `>=2.0,<3` of
  [build-system](#build-backend-and-layout) would make Poetry do an isolated build, which fetches
  an unlocked `poetry-core` inside the job that holds the token.

#### Install check

Run by the TestPyPI job only, never in a dry run. It creates a clean virtualenv and installs the
version from TestPyPI's index there, from a requirements file pinned to the `sha256` of the
reference wheel (`--require-hashes`, `--no-deps`, wheels only, pip in isolated mode), then imports
`pidgey_client`. Python runs isolated (`python3 -I`), so no module of the current directory is
loaded. The install is retried for up to the [wait bound](#release-scripts-and-their-tests),
because the index pip reads can lag behind the one the wait polls.

**Why the hash:** pip selects by name and version only. With the pin, another file added to the
index for that version is never installed.

#### Partial-upload rule

A version is two files, so an index can hold only part of it. The publish script reads
`GET <json base>/pidgey-client/<version>/json`, where the base is `https://test.pypi.org/pypi` or
`https://pypi.org/pypi`:

| Answer | Outcome |
| --- | --- |
| `404` | Nothing is served: upload, then wait. |
| `200`, every `dist/` file served with the same digest | Nothing is uploaded or waited for. Success; on TestPyPI, outside a dry run, only if the [install check](#install-check) passes. |
| `200`, a served file with a digest other than the local one | Fail. |
| `200`, a served filename missing from `dist/` | Fail. |
| `200`, otherwise (only some files served, all matching) | `twine upload --skip-existing` of the `dist/` files, which adds the missing ones, then wait. |
| Any other status, or JSON that does not parse | Fail. |

The served files are the `urls[].filename` and `urls[].digests.sha256` pairs, compared with the
files of `dist/`. The upload after a `404` also uses `--skip-existing`.

**Why:** a check on the version alone would skip a wheel-only partial upload forever on rerun,
leaving the sdist unpublished.

**Decision** (#285): `python_release_build` and both publish jobs share one executor, the house
image `darthjee/circleci_django:0.2.0`, pinned by its multi-arch index digest in
`.circleci/config.yml`, run as the `circleci` user. Its Python 3.12 and Poetry 2.5.1 are the ones
the tests use ([testing.md](testing.md#images)), and `twine` comes from the locked `release`
group.

- **One shared executor** keeps the byte-identical check meaningful, as the Node release does
  ([clients.md](../../clients.md#supply-chain)).
- The image must keep providing Poetry 2, Python, `git` and `curl`, and its Poetry must bundle a
  `poetry-core` within `>=2.0,<3` (see "Build tools of the rebuild" above).

**Rejected:** a stock `cimg/python` image (a second toolchain to track).

### Release scripts and their tests

**Decision:** new **Python-specific** scripts in `clients/scripts/`, following the npm scripts'
conventions (`set -euo pipefail`, `fail()`, no shell tracing, logic in scripts so it also runs
locally).

**Status:** the scripts and their tests are built (#353), and so are the CircleCI jobs that call
them (#354, [as built](#jobs-as-built)); both are described in
[clients/python.md](../../clients/python.md#release-scripts). The jobs are tag-only and have never
run: no `pidgey-client-python-v*` tag has been pushed, the contexts `pidgey-testpypi` and
`pidgey-pypi` and their tokens do not exist yet, and only the yanked `0.0.0` placeholder is on
PyPI. The [first release](#first-release-010) is #355, which also waits for #363.

| Script | Role |
| --- | --- |
| `python_release_lib.sh` | Sourced, never run. Reads the tag, checks the `pyproject.toml` version, and builds reproducibly. |
| `python_release_build.sh <tag> <out_dir>` | The build job: tag, version and changelog gates, build, `twine check`, expected-file lists, smoke check. |
| `python_release_publish.sh [--dry-run] --index testpypi\|pypi <tag> <dist_dir>` | The publish jobs: rebuilds and compares bytes, compares the files the index serves with `dist/` ([partial-upload rule](#partial-upload-rule)), uploads the missing ones with `twine` using `TWINE_USERNAME=__token__` and the token from the environment, then waits until the index serves every file with its digest. On TestPyPI it then runs the [install check](#install-check), also when nothing had to be uploaded. It fails if the other index's token variable is set ([Publish mechanism](#publish-mechanism)). `--dry-run` needs no token and ends before the upload, the wait and the install check. |
| `test/python_release_scripts_test.sh` | Tests of the gates, both indexes, an "already served" version (including the TestPyPI install check), a partial upload, a digest mismatch, an extra served file, unexpected answers, a failed upload, the wait timeout, a failed install or import, the wrong-token refusal, the commit time and the dry run, and that the token is never printed, put on a command line or given to anything but `twine upload`. The builds are real; the index, `twine` and the install virtualenv are faked ([as built](../../clients/python.md#release-script-tests)). Run by `clients/scripts/python_checks.sh` ([development.md](development.md#makefile-targets-and-scripts), #278). |

- **The npm scripts are not extended:** `release_lib.sh` is npm-specific (`node -p`, `npm pack`,
  `pack_cli.sh`).
- `twine` lives in a Poetry dependency group of its own (`release`), locked in `poetry.lock`. The
  build job needs `poetry sync --with release`, because the smoke check takes `poetry-core` from
  the development group; the publish jobs need only `release` (`poetry sync --only release`).
- The release build and the publish rebuild need a git checkout: `SOURCE_DATE_EPOCH` is the `HEAD`
  commit time. `PYTHON_RELEASE_SOURCE_DATE_EPOCH` stands in only where git cannot give one (the
  `clients_python` compose service has no git; the release script tests set it there). It prints a
  warning, and is refused when git answers or when `CIRCLECI` is set, so it is never used
  silently, nor in CI. The smoke check publishes nothing and needs no git.
- The scripts call `twine` as found on `PATH`, so the tests can stub it.
- The wait polls every 10 s and gives up after 300 s, and the install check retries with the same
  interval and bound. `PYTHON_RELEASE_WAIT_INTERVAL` and `PYTHON_RELEASE_WAIT_TIMEOUT` override
  both, so the tests can run the timeout cases quickly.

#### Jobs as built

`.circleci/config.yml` has the three jobs of [Trigger and job chain](#trigger-and-job-chain) (both
publish jobs are one definition with an `index` parameter); the pipeline is described in
[PyPI publish chain](../../deployment/pipeline.md#pypi-publish-chain). What the jobs do to protect
the tokens (from the #353 security review):

- All three check out the repository ([git is needed](#release-scripts-and-their-tests)) and
  restore no cache or virtualenv, so a publish job takes nothing from a job that ran third-party
  code but the built files.
- Those files are all the build job persists. The publish jobs attach them outside the checkout.
- The build job installs with `poetry sync --with release`. The publish jobs install with
  `poetry sync --only release` and `POETRY_INSTALLER_ONLY_BINARY=:all:`: context variables are
  visible to every step of a job, this one included, so nothing is built from source there.
- The scripts run with the virtualenv's `bin` on `PATH`, not through `poetry run`. The script's
  `unset` of a token does not erase it from the environment it was started with, which processes
  of the same user can read (`/proc/<pid>/environ`), and this way no `poetry` process has to be
  relied on not to be one more holder.
- The publish step has a `no_output_timeout` of 20 minutes, above the 300 s the script can wait
  for the index plus the 300 s of install retries on TestPyPI.

### Changelog

**Decision:** `clients/python/CHANGELOG.md`, in the same format as the Node packages: an empty
`## Unreleased` heading, then `## X.Y.Z` or `## X.Y.Z - YYYY-MM-DD` entries.

- The build job fails without a heading for the tag version.
- The Python checks also require a heading for the current `pyproject.toml` version, so a version
  bump adds its heading in the same change.
- It is not shipped in the wheel. Whether it ships in the sdist follows the sdist expected-file
  list (#279).

### Versioning and breaking changes

**Decision:** the same rules as the Node packages. The first real release is `0.1.0`. On `0.x`, a
breaking change bumps the minor and anything else bumps the patch. Moving to `1.0.0` is a later,
explicit decision. The version is static in `[project] version`, independent of the npm library
and of the backend.

**Breaking:** removing or renaming a public name, a keyword argument or a `PidgeyError` field;
changing a default (timeouts, retries, ambiguous-retry); retrying more cases; changing an error
code; changing a Django backend setting name or its documented behaviour (`fail_silently`, the
message mapping); raising the Python floor; adding a core runtime dependency; raising an extra's
floor; renaming or removing an extra.

**Not breaking:** adding an extra, moving the house or newest tested Python version, or adding an
optional keyword argument with a default that keeps today's behaviour.

### Rollback

**Decision:** no deletion. A bad release is **yanked** on PyPI and fixed forward with a patch
release. PyPI never allows a deleted filename to be reused, so deleting buys nothing. The
exception: if a secret leaks inside an artifact, the release is deleted and the secret rotated.

### First release (`0.1.0`)

**Decision:** `0.1.0` is published **by CI**, not by hand. Unlike npm, nothing forces a manual
first publish: the placeholder creates the project, so project-scoped tokens can be created before
the first real release. The steps:

1. Prerequisite: the [name reservation](#name-reservation) placeholder is done (done on
   2026-12-12, #348).
2. The maintainer creates a TestPyPI token and a PyPI token, each scoped to `pidgey-client`,
   stores them in the restricted `pidgey-testpypi` and `pidgey-pypi` contexts, and deletes any
   account-wide token.
3. The release PR (version `0.1.0`, changelog heading) is merged, and the tag
   `pidgey-client-python-v0.1.0` is pushed on the merge commit.
4. The chain runs build, then TestPyPI, then PyPI. The maintainer checks
   `pip install pidgey-client==0.1.0` and that `0.0.0` stays yanked.

The manual `twine upload` of the artifacts from `python_release_build.sh` stays as the emergency
runbook path.

### Docs updated later

As-built docs, written by the implementation or #286, not by this spec:

- `deployment/pipeline.md`: a "PyPI publish chain" section (jobs, tag filter, contexts, byte
  check).
- `deployment/operations.md`: release a Python client, the first-PyPI-publish checklist, manual
  emergency upload, yank a release, rotate or revoke a token.
- `deployment/variables.md`: the `pidgey-testpypi` and `pidgey-pypi` contexts and their token
  variables.
- `deployment/known-gaps.md`: no PEP 740 attestations, and the PyPI chain not exercised yet until
  `0.1.0`.
