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
- **Independent of the backend.** The client consumes the existing API; it needs no backend
  change, and it never calls `GET /v1/openapi.json` at runtime unless
  [library.md](library.md#openapi-document) decides otherwise.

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
  [Ownership](../python-client.md#ownership) (#284); the layout inside the folder (`src/` layout,
  `pyproject.toml`) in [Dependencies](#dependencies) (#275) and
  [development.md](development.md#development-environment) (#278).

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
- **Django backend module path:** under `pidgey_client` (e.g. `pidgey_client.django`)
  ([django.md](django.md#backend), #277).
- **Checks:** `clients/scripts/checks.sh` loops over the Node packages; how `python` joins the
  checks is decided in [development.md](development.md#development-environment) (#278) and
  [testing.md](testing.md#ci) (#281).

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
  `darthjee/django` images run 3.12 too. The house version follows those images when they move,
  and is never below the floor. The image and compose service choices stay with
  [development.md](development.md#development-environment) (#278) and
  [testing.md](testing.md#ci) (#281).
- **CI matrix.** The floor (`cimg/python:3.11`), the house version (3.12) and the newest stable
  minor (`cimg/python:3.15`, the newest as of 2026-12-02); versions that coincide collapse into
  one job. Each job runs the full Python checks; integration tests and the coverage upload run on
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

**Pending decision** (#275): which HTTP layer does the library use (standard library or a dependency), which extras does it declare, which build backend builds it, and which tool manages and locks its development dependencies?

## Releases

The Node packages are released by tag from CircleCI with npm trusted publishing, no stored
credential, a pack check, a changelog gate and `0.x` semver rules
([clients.md](../../clients.md#releases)).

A floor raise is a breaking change ([Python versions](#python-versions)).

**Pending decision** (#282): how is the package published (Trusted Publishing from CircleCI or GitHub Actions, or a scoped token), what triggers a release, which release scripts exist and how are they tested, what are the versioning and breaking-change rules and the changelog, and how is the first release made?
