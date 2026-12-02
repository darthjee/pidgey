# Python Client: Development (spec)

Part of the [Python client spec](../python-client.md). The development environment and the
static checks of the Python client. Its tests and CI jobs are in [testing.md](testing.md).

The model is the Node.js clients: the `clients` compose service, `make clients-checks` (run by
`make tests`) and the single entry point `clients/scripts/checks.sh`, with lint and type checks
([clients.md](../../clients.md#checks), [clients.md](../../clients.md#stack)).

## Decided

- The checks of the Python client run through `make tests`, so a green `make tests` stays the
  single local gate ([testing.md](testing.md#decided)).

## Development environment

The image runs the house Python version, 3.12, and the floor is 3.11
([packaging.md](packaging.md#python-versions)).

The image must provide a pinned Poetry 2, which manages the development dependencies;
`darthjee/python:0.2.0` ships `pipenv`, not Poetry
([packaging.md](packaging.md#development-dependencies-and-lock)).

**Pending decision** (#278): which docker image does the Python client develop and test in, which docker-compose service runs it, and which `Makefile` targets (run by `make tests`) does it add?

## Lint and types

The linter and type checker target the floor, Python 3.11
([packaging.md](packaging.md#python-versions)).

The [OpenAPI types and contract test](library.md#openapi-document) add two development
dependencies, `datamodel-code-generator` (pinned to an exact version) and `jsonschema` (pinned),
to the Poetry group. The generated module `_types_v1.py` is compared byte for byte by the
up-to-date check, so whatever formats or lints it must keep it byte-stable.

**Pending decision** (#280): which linter, formatter and type checker does the Python client use, and does the package ship a `py.typed` marker?
