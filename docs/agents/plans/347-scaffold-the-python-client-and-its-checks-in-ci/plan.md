# Plan: Scaffold the Python client and its checks in CI

Issue: [347-scaffold-the-python-client-and-its-checks-in-ci.md](../../issues/347-scaffold-the-python-client-and-its-checks-in-ci.md)

## Overview

Create the `pidgey-client` Python package under `clients/python/` with just enough code (`__version__` and one unit test) to run every check at 100 % coverage, and wire those checks into `make tests` and into a three-version CircleCI job. `python` writes the package and its tool configuration. `infra` writes the script, compose service, volumes, Makefile target and CI job, and amends the spec for the virtualenv mount. The as-built docs ship in the same PR.

## Agents involved

- [infra](infra.md)
- [python](python.md)

## Shared contracts

- **Package location and identity:** `clients/python/`, PyPI name `pidgey-client`, import name `pidgey_client`, `version = "0.0.0"` in `pyproject.toml`, and `__version__ = "0.0.0"` (a string literal) in `src/pidgey_client/__init__.py`.
- **Commands `python_checks.sh` runs, in this order, from `clients/python`, stopping at the first failure:**
  1. `poetry check --lock`
  2. `poetry sync`
  3. `poetry run ruff format --check`
  4. `poetry run ruff check`
  5. `poetry run mypy` (paths come from `[tool.mypy] files`, no arguments)
  6. `poetry run coverage run -m pytest` (unit tests only, through `testpaths = ["tests/unit"]`)
  7. `poetry run coverage report` (fails under 100 %, through `fail_under = 100`)
  8. `poetry run coverage lcov -o coverage/lcov.info`

  `python` makes these succeed with configuration in `pyproject.toml` only. `infra` calls them without extra flags. Renaming one needs both agents in the same PR.
- **Coverage report:** `clients/python/coverage/lcov.info`, with `SF:` paths relative to `clients/python` (e.g. `src/pidgey_client/__init__.py`). CI uploads it with `upload_codacy_coverage`, `prefix: clients/python`.
- **Virtualenv location (spec amendment):** in compose, `POETRY_VIRTUALENVS_PATH=/home/app/.venvs`, with `POETRY_VIRTUALENVS_IN_PROJECT` **not** set. In CI it is left unset as well, so Poetry uses its default path outside the checkout. Nothing in the package may assume `clients/python/.venv`.
- **Files the tools write under `clients/python/`, all git-ignored by `infra`:** `.coverage`, `.pytest_cache/`, `.ruff_cache/`, `.mypy_cache/` and `coverage/` (already covered by `clients/*/coverage/`). Without these entries the CI "working tree unchanged" step fails.
- **Development group** (`[tool.poetry.group.dev.dependencies]`), each pinned exactly in `poetry.lock`: `ruff`, `mypy`, `pytest`, `pytest-timeout`, `coverage`. No runtime dependencies.
