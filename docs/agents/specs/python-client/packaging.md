# Python Client: Packaging and Release (spec)

Part of the [Python client spec](../python-client.md). Where the Python client lives, what it is
called, which Python versions and dependencies it has, and how it is released.

The model is the Node.js clients, described as built in [clients.md](../../clients.md) (their
[Stack](../../clients.md#stack), [Node.js version](../../clients.md#nodejs-version),
[Releases](../../clients.md#releases), [Versioning](../../clients.md#versioning) and
[Supply chain](../../clients.md#supply-chain)).

## Decided

- **Published on PyPI**, the public Python package index.
- **Dry run on TestPyPI** before the release on PyPI.
- **One distribution** holds the library and the optional Django backend; Django support is an
  optional extra ([django.md](django.md#decided)).
- **Independent of the backend.** The client consumes the existing API; it needs no backend
  change, and it never calls `GET /v1/openapi.json` at runtime unless
  [library.md](library.md#openapi-document) decides otherwise.

## Location and names

The Node packages live in `clients/nodejs/` and `clients/cli/`; [clients.md](../../clients.md#scope)
expected any other client "in its own folder under `clients/`". The unscoped npm name `pidgey`
belongs to an unrelated library ([clients.md](../../clients.md)).

**Pending decision** (#273): does the package live in this repository (`clients/python/`) or in its own repository, what are its PyPI distribution name and import name, and is the PyPI name reserved before the first release?

## Python versions

The Node clients declare a floor with no upper bound, test the floor and the current version in
CI, and raise the floor when the runtime's major reaches end of life
([clients.md](../../clients.md#nodejs-version)). This marker also owns the Python version of the
development image ([development.md](development.md#development-environment)) and of the CI
matrix ([testing.md](testing.md#ci)).

**Pending decision** (#274): what is the `requires-python` floor, is there an upper bound, which Python versions are tested, and when is the floor raised?

## Dependencies

The Node library has zero runtime dependencies ([clients.md](../../clients.md#stack)). The first
Python version is synchronous, and an async API is a non-goal for now: the HTTP layer chosen here
must not block adding one later ([library.md](library.md#decided)).

**Pending decision** (#275): which HTTP layer does the library use (standard library or a dependency), which extras does it declare, which build backend builds it, and which tool manages and locks its development dependencies?

## Releases

The Node packages are released by tag from CircleCI with npm trusted publishing, no stored
credential, a pack check, a changelog gate and `0.x` semver rules
([clients.md](../../clients.md#releases)).

**Pending decision** (#282): how is the package published (Trusted Publishing from CircleCI or GitHub Actions, or a scoped token), what triggers a release, which release scripts exist and how are they tested, what are the versioning and breaking-change rules and the changelog, and how is the first release made?
