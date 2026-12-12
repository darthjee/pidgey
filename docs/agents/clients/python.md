# Python client (`pidgey-client`)

The Python library for Pidgey's `/v1` API, the package `pidgey-client` (imported as
`pidgey_client`), in `clients/python/`.

**Status: scaffold: `__version__` only, no client yet.** The package is at version `0.0.0`,
requires Python 3.11 or later, ships a `py.typed` marker and has no runtime dependencies. Its
checks run; it has no smoke check, integration tests or release yet. The client itself is
specified in the [Python client spec](../specs/python-client.md).

## Checks

`clients/scripts/python_checks.sh` is the single entry point of the checks. It takes no argument,
can be called from any working directory and runs, from `clients/python/`, stopping at the first
failure:

1. `poetry check --lock`, which fails on a stale `poetry.lock`;
2. `poetry sync`;
3. the ruff format check, then the ruff lint;
4. mypy in strict mode over the sources and the tests (the type annotations of the test functions
   are optional);
5. the unit tests with pytest under coverage, which must reach **100 %** of lines and branches;
6. an LCOV report, written to `clients/python/coverage/lcov.info`.

No source file is rewritten. The tools are pinned by `poetry.lock` and configured in
`clients/python/pyproject.toml`.

Both `make clients-python-checks` (which `make tests` also runs) and the CircleCI job
`clients_python_checks` call this script:

- `make clients-python-checks` runs it in the `clients_python` compose service, on Python 3.12
  ([docker/compose.md](../docker/compose.md)).
- `clients_python_checks` runs it on Python 3.11, 3.12 and 3.15, then fails if the working tree
  changed. The Codacy coverage upload is done by the 3.12 job only.

## Commands

No tooling is needed on the host. To regenerate the lock:

```bash
docker compose run --rm clients_python sh -c "cd clients/python && poetry lock"
```

To fix format and lint findings:

```bash
docker compose run --rm clients_python sh -c "cd clients/python && poetry run ruff format && poetry run ruff check --fix"
```
