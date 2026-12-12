# Plan: Implement the Python client library core

Issue: [349-implement-the-python-client-library-core.md](../../issues/349-implement-the-python-client-library-core.md)

## Overview

Turn the `clients/python/` scaffold (#347) into a complete **single-attempt** `pidgey-client`. This covers the final public surface (`PidgeyClient`, `PidgeyError`, `__version__`), option validation and the cleartext rule, request headers including `Idempotency-Key`, the full `possibly_sent` failure classification, the per-attempt deadline and `total_timeout`, the lock-protected and fork-safe connection pool, the 64 KiB response cap, token secrecy and redaction, and the generated OpenAPI types with their contract test. Everything is tested against a real local HTTP/TLS server at 100 % coverage, and the docs and a new README are written in the same change set. The retry loop is #350.

## Context

- The specs are binding and fully decided:
  - [library.md](../../specs/python-client/library.md), all sections;
  - [errors-and-retry.md](../../specs/python-client/errors-and-retry.md), Error class and codes, and Failure classification;
  - [packaging.md > Constraints handed on](../../specs/python-client/packaging.md#constraints-handed-on);
  - [testing.md](../../specs/python-client/testing.md), Tests, Local test server, Coverage, and Fast backoff and timeouts (only the parts used here);
  - [development.md > Lint and types / Generated module](../../specs/python-client/development.md#lint-and-types).
- The scaffold has `src/pidgey_client/__init__.py` (`__version__ = "0.0.0"`), `py.typed`, `tests/unit/test_version.py`, and a `pyproject.toml` with ruff (rule set including `S`, `B`, `RUF`), strict mypy, pytest (`timeout = 10`, `testpaths = ["tests/unit"]`) and coverage at `fail_under = 100` with branches.
- Checks: `clients/scripts/python_checks.sh`, run by `make clients-python-checks` in the `clients_python` compose service (`darthjee/django:0.2.0`, Python 3.12). That service mounts `./clients` and `./source/openapi` (read-only) under `/home/app/app`, so `source/openapi/v1.json` is reachable from the container at `../../source/openapi/v1.json` relative to `clients/python/`.
- **No `python` agent exists yet** (#346 is open). As for #347, the architect does the `clients/python/` work, and the commits say so ("Done by architect: the python agent (#346) does not exist yet.").

### Module layout (private unless exported)

| Module | Content |
| --- | --- |
| `pidgey_client/__init__.py` | Exports `PidgeyClient`, `PidgeyError` and `__version__` only (`__all__`). |
| `pidgey_client/_types_v1.py` | Generated from `source/openapi/v1.json` and committed; never edited by hand. |
| `pidgey_client/_errors.py` | `PidgeyError`, code constants and `_clear_chain(exc)`. |
| `pidgey_client/_secret.py` | `_Secret`: token wrapper, validity check, redaction forms, `redact(text)`. |
| `pidgey_client/_options.py` | Option validation, `base_url` parsing and the cleartext rule. |
| `pidgey_client/_pool.py` | `_PoolState` (lock, idle list, PID) and `_Pool` (take / return / close, fork check, stale probe). |
| `pidgey_client/_transport.py` | One attempt over `http.client`: phases, deadline, response cap. Returns a raw outcome or the original exception plus its phase. Never raises `PidgeyError`. |
| `pidgey_client/_client.py` | `PidgeyClient`: constructor, `send`, `close`, context manager, `__repr__` / `__reduce__`; classification and building `PidgeyError` outside any `except`. |

`_client.py` must call `time.monotonic()` (and, in #350, `time.sleep()`) through the `time` module, never `from time import ...`, so tests can patch it.

## Steps

- [01 — Development dependencies and the local test server](plan/01-dev-dependencies-and-test-server.md)
- [02 — Generated OpenAPI types and contract test](plan/02-openapi-types-and-contract-test.md)
- [03 — PidgeyError](plan/03-pidgey-error.md)
- [04 — Token secret and option validation](plan/04-secret-and-options.md)
- [05 — Connection pool](plan/05-connection-pool.md)
- [06 — Transport: one attempt over http.client](plan/06-transport.md)
- [07 — PidgeyClient: send, classification, result](plan/07-client-send.md)
- [08 — Performance and security test suite](plan/08-performance-and-security-tests.md)
- [09 — README and as-built docs](plan/09-readme-and-docs.md)

## CI Checks

- `clients/python/`: `make clients-python-checks`, which runs `clients/scripts/python_checks.sh`: lock check, sync, ruff format/lint, strict mypy, pytest under coverage at 100 % lines and branches, LCOV. CI job: `clients_python_checks`, on Python 3.11, 3.12 and 3.15, which also fails when the working tree changed.
- The fork test is POSIX only (`pytest.mark.skipif(not hasattr(os, "fork"))`); every CI image is Linux.

## Notes

- **Scope with #350:** the constructor validates `max_retries`, `retry_delay` and `retry_ambiguous`, which have no effect yet. `send` makes exactly one attempt. Structure `send` as "build request → one attempt → classify → raise or return", so #350 can wrap the attempt in a loop without reshaping it.
- **Coverage pressure:** 100 % branch coverage on the transport's phase handling needs a scripted server behaviour for every branch. Use `# pragma: no cover` only with a reason on the same line (e.g. a platform-only branch).
- **Flakiness:** timing tests use sub-second timeouts and generous **upper** bounds only. The pytest `timeout = 10` guards hangs (e.g. a fork deadlock).
- **Security review:** once the implementation is on the PR, ask the `security` agent to review it against library.md > Performance and security, especially the token-in-frames and fork-with-lock-held cases.
- Version stays `0.0.0`. No changelog (#353), no smoke check or file lists (#353), no Django (#351), no integration tests (#352).
