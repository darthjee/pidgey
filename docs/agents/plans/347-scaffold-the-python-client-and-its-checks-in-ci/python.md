# Python Plan: Scaffold the Python client and its checks in CI

Main plan: [plan.md](plan.md)

## Shared contracts

- Produce `clients/python/` with `pyproject.toml` (name `pidgey-client`, `version = "0.0.0"`) and `src/pidgey_client/__init__.py` defining `__version__ = "0.0.0"`.
- Make all eight commands of `python_checks.sh` pass from `clients/python` with **no arguments beyond those listed** (see [plan.md](plan.md#shared-contracts)): `poetry check --lock`, `poetry sync`, `poetry run ruff format --check`, `poetry run ruff check`, `poetry run mypy`, `poetry run coverage run -m pytest`, `poetry run coverage report`, `poetry run coverage lcov -o coverage/lcov.info`.
- The LCOV report lands at `clients/python/coverage/lcov.info`, with `SF:` paths relative to `clients/python`.
- Do not assume the virtualenv lives in `clients/python/.venv`: compose puts it under `/home/app/.venvs`.
- The development group is `ruff`, `mypy`, `pytest`, `pytest-timeout` and `coverage`, nothing else.

## Steps

- [01 — Package skeleton and pyproject.toml](python/01-package-skeleton.md)
- [02 — Development dependencies and poetry.lock](python/02-dev-dependencies-and-lock.md)
- [03 — First unit test](python/03-first-unit-test.md)
- [04 — As-built docs stub](python/04-docs-stub.md)

## CI Checks

- `clients/python`: `make clients-python-checks` (CI job: `clients_python_checks`, matrix 3.11 / 3.12 / 3.15)

## Notes

- **Blocked on #346:** the `python` agent (`.claude/agents/python.md`) does not exist yet (#346 is open). Implement this plan only after #346 merges, or `architect` does this part itself, following `docs/agents/specs/python-client/agent.md`.
- `security` is consulted (through `architect`) before the five development dependencies are added (agent.md > Boundary with the other agents, rule 5).
- Out of scope, each owned by a later row of #285: OpenAPI types, `datamodel-code-generator`, `jsonschema` and `trustme` (row 4); `django`, `django-stubs`, the `django` extra and their per-Python constraints (row 6); `tests/integration/` (row 7); `wheel-files.txt`, `sdist-files.txt` and the smoke check (row 8).
- Before the PR, check by hand, without committing, that each tool fails on bad input: a format change, an untyped function in `src/`, an uncovered branch, a stale lock. List these checks in the PR description.
