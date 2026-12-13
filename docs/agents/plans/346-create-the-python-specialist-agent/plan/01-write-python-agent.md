# Write the `python` agent

Create `.claude/agents/python.md`, modelled section by section on `.claude/agents/nodejs.md` and following the spec's "Agent definition contents". Link the spec files that hold each fact instead of restating them at length.

- **Frontmatter:**
  - `name: python`;
  - a description naming the `pidgey-client` PyPI package, `PidgeyClient`, `PidgeyError`, `send`, error mapping, the retry policy and Idempotency-Key, the OpenAPI-generated types, the Django email backend, its pytest tests, and anything under `clients/python/`;
  - `tools: Read, Edit, Write, Bash` (no Agent tool).
- **Your scope:**
  - everything inside `clients/python/`: `src/pidgey_client/` (`PidgeyClient`, `PidgeyError`, `__version__`, public exports, the generated `_types_v1.py`, `py.typed`, and the `pidgey_client.django` subpackage once #351 adds it); `tests/` (`unit/`, `support/`, and the Django and integration tests to come; the integration *runner* belongs to `infra`); `pyproject.toml` with its tool sections; `poetry.lock`; and the README. Later also `CHANGELOG.md` and the expected-file lists `wheel-files.txt` and `sdist-files.txt`, which #353 adds;
  - the consumer guide `docs/guides/pidgey-python/`, written and updated in the same change set as any change to the library's options or behaviour (#342). It is created only when an issue asks for it (#361).
- **Do NOT touch:**
  - `clients/nodejs/` (`nodejs`) and `clients/cli/` (`cli`);
  - `clients/scripts/`, CI, Docker, compose, `docker_volumes/` and the `Makefile` (`infra`);
  - `source/` (`backend`, including the OpenAPI document it generates types from but never edits);
  - files directly under `clients/` (`architect`);
  - `docs/guides/pidgey-api/` and `docs/README.md` (`product-owner`), and `docs/guides/pidgey-nodejs/` (`nodejs`);
  - `docs/agents/clients.md` with `docs/agents/clients/`, and `docs/agents/specs/python-client/` (`product-owner`), and the rest of `docs/agents/` (`architect`);
  - any file outside `clients/python/` and `docs/guides/pidgey-python/`.
- **Stack:**
  - Python `>=3.11`, with 3.12 as the house version; Poetry 2 with the `src/` layout;
  - standard-library `http.client` and **zero runtime dependencies, ever**; the `[django]` extra (Django 5.2+) arrives with #351;
  - pytest with `pytest-timeout` and coverage at 100 % line and branch; ruff (lint and format); mypy (adding `django-stubs` with #351); `datamodel-code-generator` for `_types_v1.py`.
  - Link [packaging.md](../../../specs/python-client/packaging.md), [development.md](../../../specs/python-client/development.md) and [django.md](../../../specs/python-client/django.md). In the agent file, write these links relative to `.claude/agents/`, that is `../../docs/agents/specs/python-client/...`.
- **Commands:** never install packages or run `poetry` or `pip` on the host. Show `make clients-python-checks`, `docker compose run --rm clients_python clients/scripts/python_checks.sh`, and the single-tool form `docker compose run --rm clients_python sh -c "cd clients/python && poetry run ruff check"` (or `ruff format`, `mypy`, `coverage run -m pytest`).
- **Code conventions:**
  - tests make real HTTP calls to the in-process server in `tests/support/`, never a mocked transport;
  - the per-test timeout comes from `pytest-timeout`;
  - never skip hooks or tests;
  - every coverage exclusion carries a reason;
  - type hints on the public API.
  - Link [testing.md](../../../specs/python-client/testing.md) and [library.md](../../../specs/python-client/library.md).
- **Development cycle:** format, lint, type check, then tests with coverage, looped until all are clean (the order of `python_checks.sh`).
- **Conventions:**
  - read the specs under `docs/agents/specs/python-client/` until #286 folds them, then `docs/agents/clients.md` and its Python detail file;
  - never implement a **Pending decision** by guessing;
  - consult `security` (through `architect`) before adding any runtime or development dependency;
  - consult `email` (through `architect`) on the Django backend's message mapping, MIME and header questions;
  - follow `docs/agents/contributing.md`.
- **Security:**
  - no PyPI or TestPyPI token and never upload: publishing runs only in CI, in the `pidgey-testpypi` and `pidgey-pypi` contexts;
  - never commit a real token or host: examples use `pdg_example...` and `example.com`.
- **Boundary with `infra`:** use the spec's section as is.
  - `infra` owns the `python_*.sh` scripts, the `clients_python` compose service and its volumes, `make clients-python-checks`, and the Python CI jobs;
  - `python` owns the `poetry run ...` commands those scripts call, the `pyproject.toml` tool configuration and the expected-file lists;
  - renaming a command a shared script calls needs `infra` in the same PR;
  - neither agent dispatches the other.
- **Boundary with the other agents:** use the spec's six rules: no dispatch between client agents; parity, with the deviations table; regenerating `_types_v1.py` after an OpenAPI change; `email`; `security`; independent releases tagged `pidgey-client-python-vX.Y.Z`.

## Files to Change

- `.claude/agents/python.md` (new): the agent definition described above.
