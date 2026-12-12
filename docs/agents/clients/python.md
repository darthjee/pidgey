# Python client (`pidgey-client`)

The Python library for Pidgey's `/v1` API, the package `pidgey-client` (imported as
`pidgey_client`), in `clients/python/`.

**Status: library core.** `PidgeyClient`, `PidgeyError` and `__version__` are built. Each `send`
makes **one attempt**: there are no retries until #350, so `max_retries`, `retry_delay` and
`retry_ambiguous` are validated but have no effect. There is no Django backend (#351), integration
test (#352), smoke check or release (#353) yet. The package is at version `0.0.0`, requires Python
3.11 or later, ships a `py.typed` marker and has no runtime dependencies.

The behaviour is specified in the [Python client spec](../specs/python-client.md). The usage is in
`clients/python/README.md`, which is also the PyPI long description.

## Modules

In `clients/python/src/pidgey_client/`. Only the three names exported by `__init__.py` are public.

| Module | Content |
| --- | --- |
| `__init__.py` | Exports `PidgeyClient`, `PidgeyError` and `__version__`. |
| `_version.py` | The `__version__` literal, kept equal to `pyproject.toml` by a test. |
| `_client.py` | `PidgeyClient` (constructor, `send`, `close`, context manager), the `SendResult` type, the classification of failures and the building of `PidgeyError`. |
| `_options.py` | Validation of the options and of the `send` arguments, the `base_url` parsing, the cleartext rule and the JSON request body. |
| `_errors.py` | `PidgeyError`, the client-local codes and the clearing and redaction of the cause chain. |
| `_secret.py` | The wrapper holding the token and its redaction forms. |
| `_pool.py` | The lock-protected, fork-safe pool of idle connections and the stale-connection check. |
| `_transport.py` | One attempt over `http.client`: connecting, the phases, the deadline and the response cap. It never raises `PidgeyError`. |
| `_types_v1.py` | `TypedDict` types generated from `source/openapi/v1.json`, committed and never edited by hand. |

## As-built details

Facts of the built client beyond the spec:

- `base_url` must be visible ASCII.
- A leading byte order mark in a response is ignored.
- The name resolution is not bounded by `timeout`.
- The token is also redacted from the messages of the cause chain, because `http.client` can quote
  what a server answered (a bad status line).
- `send` has no `integration` argument: the generated `SendMessageRequest` lists the
  [selector](../api/endpoints/sending.md#request-selector), but the client never sends it.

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
`clients/python/pyproject.toml`. Besides the lint, type, test and coverage tools, the development
dependencies are:

| Dependency | Use |
| --- | --- |
| `datamodel-code-generator` | Generates `_types_v1.py`; the contract test regenerates it and fails when the committed module differs. |
| `jsonschema` | The contract test validates request bodies and response fixtures against the OpenAPI document. |
| `trustme` | Throwaway certificates for the TLS tests against the local server. |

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

To regenerate `_types_v1.py`, in the same change set as a change to `source/openapi/v1.json` (the
arguments are `GENERATOR_ARGUMENTS` of `tests/unit/test_contract.py`; keep them identical):

```bash
docker compose run --rm clients_python sh -c "cd clients/python && poetry run python -m datamodel_code_generator --input ../../source/openapi/v1.json --input-file-type openapi --output-model-type typing.TypedDict --formatters ruff-check ruff-format --disable-timestamp --target-python-version 3.11 --output src/pidgey_client/_types_v1.py"
```

To fix format and lint findings:

```bash
docker compose run --rm clients_python sh -c "cd clients/python && poetry run ruff format && poetry run ruff check --fix"
```
