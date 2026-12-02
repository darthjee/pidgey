# Issue: Enhance the Python client specs: dependencies

## Description

Enhancement sub-issue of epic #271: decide **the dependencies** for the Python client and record the decision in its specs.

- Parent epic: #271 ("Create and publish a Python client for Pidgey").
- Depends on: #272 (*Write the Python client specs*, merged) and #273 (package name and location, merged).
- Docs only: edits the spec files under `docs/agents/specs/python-client/` and replaces only this sub-issue's **Pending decision** markers in the hub `docs/agents/specs/python-client.md`. No code, CI or agent change.
- Owner: `product-owner`.

## Problem

The HTTP layer and the build tooling of the Python client are undecided. Options from #271: `requests` (`>=2.31,<3`; synchronous, fits Django's sync `send_mail`), `httpx` (async later; new dependency tree), stdlib `urllib.request` (zero runtime dependencies, as the Node client's rule, but hand-rolled JSON/timeouts). The build backend (hatchling, poetry-core, setuptools) and the development dependency tool (Poetry, uv, pip-tools, plain pip) are also open.

## Expected Behavior

- `docs/agents/specs/python-client/packaging.md > Dependencies` replaces the `**Pending decision** (#275)` marker with the decisions below: the HTTP layer and the zero-runtime-dependency rule, the version-range rule, the single Django extra, the build backend and layout, and the development dependency/lock tool, each with its reason.
- The choice is checked against the behaviour requirements (no redirect following, timeouts, telling a failure before the request was sent from one after it), in a table, without deciding what #276 owns.
- Rejected alternatives are recorded with their reasons, as `docs/agents/clients.md` does for the Node client.
- Constraints for other sub-issues (#276, #277, #278, #279, #282, #283) are stated as hand-offs in `packaging.md`, not decided there; where a sibling file's section already exists, it links to `packaging.md#dependencies` rather than repeating it.
- The `#275` row is removed from the hub's **Pending decisions** table in `docs/agents/specs/python-client.md`.
- Docs only: no code, CI, image or agent change.

## Solution

Write the decisions below into `packaging.md > Dependencies` (as `product-owner`), in the spec's usual shape: **Decision**, the reasons, **Rejected**.

### Scope boundaries

In scope for #275 (and only these):

- The HTTP layer (standard library or a dependency) and the runtime dependency rule.
- The **set** of extras the distribution declares.
- The build backend and the in-folder layout (`clients/python/pyproject.toml`, `src/` layout).
- The tool that manages and locks development dependencies.

Out of scope, handed to the owning markers as constraints (not decided here):

- The extra's **name**, the backend module path and the supported **Django range** → #277.
- Timeout values, redirect handling as an error, error classes, the `possiblySent` rule and the
  retry policy → #276 (this issue only checks that the chosen layer **can** support them).
- Connection reuse, thread safety, body caps, token hiding → #283.
- The docker image and compose service (which must provide the chosen tool) → #278.
- Test framework, the build smoke check and the expected file list → #279.
- Which dev tools are locked (linter, formatter, type checker) → #280.
- The release build and publish, and the versioning impact of dependency changes → #282.

### HTTP layer

**Decision:** the standard library's **`http.client`** (`HTTPSConnection` / `HTTPConnection`),
with `json` and `ssl` from the standard library. **Zero runtime dependencies**, as the Node
library (`docs/agents/clients.md > Stack`).

Checked against the behaviour the client needs:

| Need | How `http.client` covers it |
| --- | --- |
| No redirect following | `http.client` never follows redirects: a 3xx is an ordinary response, which #276 turns into an error. The `POST` is never replayed and the token goes to no other host. |
| Timeouts | `timeout` on the connection bounds the connect and every socket operation. A per-attempt deadline is enforced by resetting the socket timeout to the time remaining before each phase (send, response headers, body read; the body is small and capped by #283). Values and defaults are #276's. |
| Sent vs. not sent | The phases are separate calls: `connect()` (DNS, TCP, TLS handshake), `request()` (writes the request), `getresponse()` / `read()`. A failure in `connect()` (`socket.gaierror`, `ConnectionRefusedError`, a connect timeout, `ssl.SSLCertVerificationError`, other `ssl.SSLError` during the handshake) proves nothing was sent. A failure from `request()` on is ambiguous. This is more precise than the Node client's cause-code heuristic; the full rule is #276's. |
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

### Runtime dependency version ranges

**Decision:** with zero runtime dependencies, the only ranges are those of the extra. Rule for
any range the package declares (in an extra, or later in the core): **a floor only, no upper
cap**, for the same reason as `requires-python` (with Poetry, a cap on a library propagates to
every consumer). A cap is added only for a version known to break the client, and removed when
the client supports it.

**Rejected:** caret or `<next-major` caps (e.g. `django>=5.2,<7`): they make consumers' resolvers
refuse new majors the client may already support.

### Extras

**Decision:** exactly **one** extra, for Django support. Installing it pulls in Django; a plain
install pulls in nothing. Its name, the backend module path and the Django floor are #277's,
following the range rule above; the floor must include Django 5.2 LTS
(`django.md > Backend`).

**Rejected:**

- Reserving an `[async]` extra now: the async API is a non-goal; an empty extra promises a
  feature that does not exist.
- A `[dev]` or `[test]` extra for development tools: development dependencies live in the
  development tool's groups (below) and are never published as installable extras.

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
  the lock (`poetry install`), and `poetry check --lock` fails the checks when `poetry.lock` is
  stale against `pyproject.toml`.
- The lock pins the development tools only; consumers resolve the published metadata, never the
  lock.
- Constraint for #278: the development image must provide a pinned Poetry 2. The current
  `darthjee/python:0.2.0` ships `pipenv`, not Poetry, so #278 installs Poetry on top of it or
  picks another image.

**Rejected:**

- `uv`: fast and standards-based, but no house image or project uses it yet; reconsidered if the
  house images move to it.
- `pipenv` (the tool of `darthjee/python`): built for applications; `Pipfile` duplicates
  `pyproject.toml` and does not describe a distributable package.
- `pip-tools` or plain `pip`: a hand-maintained lock, or none.

### Edge cases

- **Proxies:** `http.client` does not read `HTTP(S)_PROXY`/`NO_PROXY`. Parity with the Node client,
  whose `fetch` does not either; no proxy support in the first version, said in the README.
- **Trust store:** the system CA store is used (no `certifi`). On the slim Debian images it comes
  from `ca-certificates`; on a python.org macOS build the consumer must have run its
  "Install Certificates" step. Whether the client accepts a caller `ssl.SSLContext` is #276's
  surface.
- **Stale keep-alive connection:** a reused connection closed by the server fails on `request()`
  or `getresponse()`, which the phase rule classifies as ambiguous. How the client avoids turning
  an idle close into an ambiguous error (e.g. reconnecting only when no byte of the request was
  written, or not reusing an idle connection) is handed to #276 and #283.
- **IPv6 / several addresses:** `socket.create_connection` tries each resolved address in turn;
  the connect timeout applies per address. #276 states this when it sets the defaults.

### Backward compatibility

No released Python package exists yet, so nothing breaks. For later releases (rules owned by
#282): adding a runtime dependency to the core, raising an extra's floor or renaming or removing
an extra is a breaking change; adding an extra is not.

### Testing strategy

#279 owns the framework and tooling; the chosen layer adds these required cases, run against a
real local HTTP server (standard library `http.server` in a thread), not mocked HTTP:

- a 3xx is not followed;
- a connect failure (refused port) is classified as not sent;
- a TLS verification failure is classified as not sent;
- a server that reads the request and drops the connection, or stalls past the timeout, is
  classified as ambiguous;
- the per-attempt deadline holds against a server that drips its response.

The build smoke check (#279) installs the built wheel and sdist into a clean environment with no
other package and imports `pidgey_client`, which also proves the zero-dependency rule.

### Performance and security

- **Supply chain:** no runtime dependency, so nothing transitive to audit or pin for consumers;
  the build backend is the only build-time dependency.
- **TLS:** verification is never off by default; whether an opt-out exists is #276's.
- **Performance:** one small request per email; the `http.client` overhead is negligible next to
  the SMTP round trip. Connection reuse is #283's.
- **What ships:** the wheel holds `pidgey_client` and its metadata only (no tests, fixtures or
  lock). The expected-file-list check, the counterpart of the Node pack check, is handed to #279
  (smoke check) and #282 (release).
