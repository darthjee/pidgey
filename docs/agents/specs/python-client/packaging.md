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
- **Published on PyPI**, the public Python package index.
- **Dry run on TestPyPI** before the release on PyPI.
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
- The folder is named after the runtime, like `clients/nodejs/`. Its owning agent is decided in
  [Ownership](../python-client.md#ownership) (#284). Inside the folder: `pyproject.toml`, the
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
  resolves to it. The first real release ([Releases](#releases), #282) supersedes it.
- With the project existing, #282 can configure a trusted publisher on it directly (no pending
  publisher).

**Why it differs from npm:** the npm `0.0.0` placeholders were dropped because `0.1.0` was
published by hand soon after ([clients.md](../../clients.md#releases)). Here the first PyPI release
waits on several sub-issues (#274 to #283), and a PyPI pending publisher does not stop anyone else
from registering the name: only an upload reserves it.

**Rejected:** claiming the name with the first release (the name stays open for the whole epic);
a pending trusted publisher only (it does not reserve the name).

**Pending maintainer step** (not done yet). This change performs no upload: agents hold no PyPI
credential. When ready, the maintainer:

1. Builds the placeholder in a temporary directory, outside the repository, with
   `python -m build`.
2. Uploads it to TestPyPI: `twine upload --repository testpypi dist/*`.
3. Uploads it to PyPI: `twine upload dist/*`.
4. Yanks `0.0.0` on PyPI, in the project's web UI.
5. Deletes the API token.
6. Confirms both projects (PyPI and TestPyPI) are owned by the maintainer's 2FA account.

#282 marks this step as done, with its date, when it writes [Releases](#releases), so #286 can
fold it into the as-built docs.

### Constraints for other sub-issues

These are handed to the owning markers, not decided here:

- **Release tag:** the npm library is released by `pidgey-client-vX.Y.Z` tags, so the Python
  package must not reuse that pattern although its distribution name is the same
  ([Releases](#releases), #282).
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
  is breaking (versioning rules in [Releases](#releases), #282). Moving the house version or the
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
| Timeouts | `timeout` on the connection bounds the connect and every socket operation. A per-attempt deadline is enforced by resetting the socket timeout to the time remaining before each phase (send, response headers, body read; the body is small and capped by #283). Values and defaults are in [library.md](library.md#timeouts-and-redirects). |
| Sent vs. not sent | The phases are separate calls: `connect()` (DNS, TCP, TLS handshake), `request()` (writes the request), `getresponse()` / `read()`. A failure in `connect()` (`socket.gaierror`, `ConnectionRefusedError`, a connect timeout, `ssl.SSLCertVerificationError`, other `ssl.SSLError` during the handshake) proves nothing was sent. A failure from `request()` on is ambiguous. This is more precise than the Node client's cause-code heuristic; the full rule is in [errors-and-retry.md](errors-and-retry.md#failure-classification). |
| TLS | `ssl.create_default_context()`: certificate and hostname verification on, the system trust store. |
| Connection reuse | Keep-alive on a kept `HTTPSConnection`; one is not thread-safe, so how it is shared (per thread, or a lock) is #283's. |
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
  ([library.md](library.md#timeouts-and-redirects)). How a connection is kept is #283's
  ([library.md](library.md#performance-and-security)).
- **IPv6 / several addresses:** `socket.create_connection` tries each resolved address in turn;
  the connect timeout applies per address. Accepted and stated in the README: a black-holed first
  address can use up the whole attempt ([library.md](library.md#timeouts-and-redirects)).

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
- **Releases** (#282, [Releases](#releases)): adding a runtime dependency to the core, raising an
  extra's floor or renaming or removing an extra is a breaking change; adding an extra is not
  (no released Python package exists yet, so nothing breaks now). The expected-file-list check
  also guards the release.
- **Connection reuse and safety** (#283): how a kept connection is shared across threads, the
  response body cap and token hiding ([library.md](library.md#performance-and-security)).

### Security and performance

- **Supply chain:** no runtime dependency, so nothing transitive to audit or pin for consumers;
  the build backend is the only build-time dependency.
- **TLS:** verification is never off by default.
- **Performance:** one small request per email; the `http.client` overhead is negligible next to
  the SMTP round trip.

## Releases

The Node packages are released by tag from CircleCI with npm trusted publishing, no stored
credential, a pack check, a changelog gate and `0.x` semver rules
([clients.md](../../clients.md#releases)).

A floor raise is a breaking change ([Python versions](#python-versions)).

**Pending decision** (#282): how is the package published (Trusted Publishing from CircleCI or GitHub Actions, or a scoped token), what triggers a release, which release scripts exist and how are they tested, what are the versioning and breaking-change rules and the changelog, and how is the first release made?
