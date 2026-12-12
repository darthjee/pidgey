# Infra Plan: Scaffold the Python client and its checks in CI

Main plan: [plan.md](plan.md)

## Shared contracts

- `clients/scripts/python_checks.sh` runs, from `clients/python`, in order, stopping at the first failure: `poetry check --lock`, `poetry sync`, `poetry run ruff format --check`, `poetry run ruff check`, `poetry run mypy`, `poetry run coverage run -m pytest`, `poetry run coverage report`, `poetry run coverage lcov -o coverage/lcov.info`. `python` makes them pass through `pyproject.toml`. Add no flags.
- The coverage report is `clients/python/coverage/lcov.info`, with `SF:` paths relative to `clients/python`.
- The virtualenv in compose lives under `/home/app/.venvs` (`POETRY_VIRTUALENVS_PATH`), with `POETRY_VIRTUALENVS_IN_PROJECT` unset. Leave both unset in CI.
- Git-ignore, under `clients/python/`: `.coverage`, `.pytest_cache/`, `.ruff_cache/`, `.mypy_cache/` (`coverage/` is already covered by `clients/*/coverage/`).

## Steps

- [01 — Amend the spec for the virtualenv mount](infra/01-amend-spec-venv-mount.md)
- [02 — Volumes and .gitignore](infra/02-volumes-and-gitignore.md)
- [03 — Compose service clients_python](infra/03-compose-service.md)
- [04 — python_checks.sh](infra/04-python-checks-script.md)
- [05 — Makefile targets](infra/05-makefile-targets.md)
- [06 — CI job clients_python_checks](infra/06-ci-job.md)
- [07 — As-built docker and pipeline docs](infra/07-as-built-docs.md)

## CI Checks

- `.circleci/config.yml`: `circleci config validate` (local), then the PR's pipeline: `clients_python_checks` (three instances), `coverage_final`, `clients_integration`.
- Whole repo: `make tests`.

## Notes

- Step 01 is the first commit of the PR, before any code (spec Conventions: a spec change found during implementation updates the spec files first).
- The `.gitkeep` loss was reproduced on 2026-12-12 with `darthjee/django:0.2.0` (Poetry 2.5.1): with the volume mounted at `clients/python/.venv`, the first `poetry sync` wipes the folder, including the committed `.gitkeep`, and writes its own `.gitignore`. With the volume at `/home/app/.venvs` and `POETRY_VIRTUALENVS_PATH`, Poetry writes a named subfolder (`<name>-<hash>-py3.12`) and the volume's `.gitkeep` stays. The Poetry cache volume keeps its `.gitkeep` too. Check that again after the first `make clients-python-checks` (`git status --porcelain -- docker_volumes` empty).
- Out of scope: `python_smoke_test.sh` (row 8), `python_integration.sh` and the `clients_integration` volume changes (row 7), the release jobs (row 9). Do not add stubs for them.
- An npm release now also waits for `clients_python_checks` through `release_checks`. This was decided in testing.md > Workflow placement.
