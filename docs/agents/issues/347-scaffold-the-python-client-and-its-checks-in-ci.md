# Issue: Scaffold the Python client and its checks in CI

## Description

Row 2 of the Python client breakdown (epic #271, decided in #285).

Scaffold `clients/python/` and its checks, so the package is checked from its first commit.

- Owner: `python` (CI config with `infra`).
- Depends on: #346 (the `python` agent).
- Specs: [development.md](docs/agents/specs/python-client/development.md) (all), [testing.md](docs/agents/specs/python-client/testing.md) (CI), [packaging.md](docs/agents/specs/python-client/packaging.md) (Location, Python versions, Dependencies).

## Problem

The Python client specs are final (#285), but `clients/python/` does not exist. The checks need to be in place before any library code (row 4 onward), so code is never written without lint, type checks and the 100 % coverage threshold, and the threshold is never added after the fact. Without this scaffold, rows 4 to 8 have no package, no image, no `make` target and no CI job to build on.

## Expected Behavior

- `clients/python/` with `pyproject.toml` (PEP 621), `poetry.lock`, `src/pidgey_client/__init__.py` (`__version__ = "0.0.0"`), `src/pidgey_client/py.typed` and `tests/unit/`.
- `clients_python` compose service on `darthjee/django:0.2.0`, with the venv volume at `/home/app/.venvs` (`POETRY_VIRTUALENVS_PATH`) and the Poetry cache volume, and `make clients-python-checks` wired into `make tests` right after `make clients-checks`.
- `clients/scripts/python_checks.sh`: `poetry check --lock`, `poetry sync`, ruff (format check and lint), mypy `--strict`, pytest under `coverage` at 100 % (lines and branches), and the LCOV report.
- `clients_python_checks` CI job across the three Python versions (3.11, 3.12, 3.15), with the coverage upload from the 3.12 instance only, plus the additive `requires` changes to `coverage_final`, `clients_integration` and `release_checks`.
- `docs/agents/clients/python.md` stub as the as-built hub, and updates to the as-built docker and pipeline docs.
- `development.md` amended for the venv mount, in the first commit.

## Solution

### Scope boundaries

In this issue:

- `clients/python/`: `pyproject.toml` (PEP 621 `[project]`, `poetry-core` backend, `requires-python = ">=3.11"`, zero runtime dependencies, the `[tool.ruff]`, `[tool.mypy]`, `[tool.pytest.ini_options]` and `[tool.coverage.*]` configuration from the specs), `poetry.lock`, `src/pidgey_client/__init__.py` and `src/pidgey_client/py.typed`, `tests/unit/`.
- The `clients_python` compose service, the `docker_volumes/` folders, `make clients-python-checks`, and `make tests` calling it right after `make clients-checks`.
- `clients/scripts/python_checks.sh`, steps 1 to 4 of [development.md > Makefile targets and scripts](docs/agents/specs/python-client/development.md#makefile-targets-and-scripts): `poetry check --lock`, `poetry sync`, `ruff format --check`, `ruff check`, `mypy`, `coverage run -m pytest`, `coverage report` (100 %, lines and branches), `coverage lcov -o coverage/lcov.info`.
- The `clients_python_checks` CI job and its placement from [testing.md > CI](docs/agents/specs/python-client/testing.md#ci): the Job, Images and Workflow placement subsections, the coverage upload, and the additive changes to `coverage_final`, `release_checks` and the `requires` of `clients_integration`.

Out of scope, each left to the row that owns it in #285:

- **Build smoke check** (`clients/scripts/python_smoke_test.sh`, `wheel-files.txt`, `sdist-files.txt`): row 8. In this issue `python_checks.sh` ends after the LCOV report, and row 8 adds the smoke check call. No empty stub: a check that checks nothing would look green.
- **OpenAPI types and contract test** (`datamodel-code-generator`, `jsonschema`, `_types_v1.py`): row 4.
- **`trustme`** and the local test server: row 4.
- **Django** (`django` and `django-stubs` with the per-Python constraints of testing.md > Django per Python version, the `django` extra, the Django matrix): row 6.
- **Integration** (`python_integration.sh`, the `clients_integration` volume changes): row 7.
- **Release jobs**: row 9.

### Alternative solutions

**Decision:** one issue, as #285 decided, with `python` owning the package and `infra` owning `.circleci/config.yml`, the compose service and the `Makefile`.

**Rejected:** splitting the CI job into its own issue. The checks must run in CI from the first commit of the package ("checks before code"), and the job only runs the script this issue writes, so splitting would mean two PRs that can't be tested apart.

### Edge cases

- **Coverage on an almost empty package.** The package is not empty: `__init__.py` defines `__version__ = "0.0.0"` (the string literal the library spec asks for), and `pyproject.toml` declares `version = "0.0.0"`. The first unit test is the required "`__version__` equal to `pyproject.toml`" case ([testing.md](docs/agents/specs/python-client/testing.md)), read with `tomllib`. That makes coverage measure a real file at 100 %, so `coverage report` never stops on "No data to report". Row 10 moves both to `0.1.0`.
- **The virtualenv volume loses its `.gitkeep`.** Checked on 2026-12-12 with `darthjee/django:0.2.0` (Poetry 2.5.1). With `POETRY_VIRTUALENVS_IN_PROJECT=true` and the volume mounted at `clients/python/.venv`, the first `poetry sync` wipes the folder: the committed `.gitkeep` is deleted, and the folder gets a `.gitignore` of its own. **Spec amendment:** the venv volume is mounted at `/home/app/.venvs` instead, with `POETRY_VIRTUALENVS_PATH=/home/app/.venvs` and without `POETRY_VIRTUALENVS_IN_PROJECT`. Poetry then writes a named subfolder (`pidgey-client-<hash>-py3.12`), and `.gitkeep` stays at the volume root (checked in the same run). The Poetry cache volume keeps its `.gitkeep` too. As a bonus, a new Python minor in the image tag gets a fresh venv folder automatically: the "empty the volume" step in development.md > Edge cases is no longer needed. The implementation's first commit updates [development.md > Dependencies and cache](docs/agents/specs/python-client/development.md#dependencies-and-cache), Compose service and Edge cases to match, before any code, following the spec Conventions. In CI the job runs in the image itself, without compose, so nothing changes there.
- **Working tree unchanged in CI.** `coverage run` writes `clients/python/.coverage`, and pytest, ruff and mypy write `.pytest_cache/`, `.ruff_cache/` and `.mypy_cache/`. All four go in `.gitignore`. Without that, the CI "working tree unchanged" step fails. `clients/python/coverage/` is already covered by `clients/*/coverage/`.
- **Stale lock and venv drift:** handled by `poetry check --lock` and `poetry sync`, as the spec says.

### Backward compatibility

Additive only. The Node service, scripts, `make clients-checks` and the Node CI jobs stay as they are. `make tests` gains one step, which pulls `darthjee/django:0.2.0` the first time. An npm release now also waits for `clients_python_checks` through `release_checks`, as testing.md > Workflow placement decided.

### Testing strategy

- `make clients-python-checks` and `make tests` green locally.
- `circleci config validate` before pushing, then the PR's own pipeline: the three `clients_python_checks` instances green, the working-tree step green, and one Codacy partial upload, from the 3.12 instance only.
- The scaffold must fail when it should. Before the PR, check by hand, without committing: a formatting change fails `ruff format --check`, an untyped function in `src/` fails mypy, an uncovered branch fails `coverage report`, and a stale `poetry.lock` fails `poetry check --lock`. List these checks in the PR description.

### Performance & security considerations

- Development dependencies in this issue are only what it runs: `ruff`, `mypy`, `pytest`, `pytest-timeout` (`timeout = 10`) and `coverage`, each pinned exactly by `poetry.lock`. Later rows add theirs with the code that needs them. A cold `poetry sync` is a few seconds, warm runs are close to a no-op, and ruff and mypy on one module take seconds.
- The bandit rules (`S`) are on from the first commit.
- `clients_python_checks` holds no context and no secret. The Codacy token is the existing project variable used by the other uploads. The only network access is `poetry sync` reaching PyPI.

### Docs

The as-built docs describe the system as built ([contributing.md](docs/agents/contributing.md)), so this issue updates them in the same change:

- `docs/agents/clients/python.md` stub: what the package is, where it lives, its status ("scaffold: no client yet"), how to run the checks, how to regenerate the lock and fix lint findings, and a link to the spec hub.
- `docs/agents/clients.md`: a folder table row and an index link to `clients/python.md`, nothing more.
- `docs/agents/docker/compose.md`, `docker/makefile.md` and `docker/volumes.md`: the `clients_python` service, `clients-python-checks` and the `tests` line, and the two volumes.
- `docs/agents/deployment/pipeline.md`: a `clients_python_checks` row, and the changed `requires` of `coverage_final`, `clients_integration` and `release_checks`.

Folding the rest of the specs into the as-built docs stays with #286.
