# Python Client: Development (spec)

Part of the [Python client spec](../python-client.md). The development environment and the
static checks of the Python client. Its tests and CI jobs are in [testing.md](testing.md).

The model is the Node.js clients: the `clients` compose service, `make clients-checks` (run by
`make tests`) and the single entry point `clients/scripts/checks.sh`, with lint and type checks
([clients.md](../../clients.md#checks), [clients.md](../../clients.md#stack)).

## Decided

- The checks of the Python client run through `make tests`, so a green `make tests` stays the
  single local gate ([testing.md](testing.md#decided)).
- **Stock image `darthjee/django:0.2.0`**, used as is: no folder under `dockerfiles/`
  ([Image](#image)).
- **One-off docker-compose service `clients_python`**, with the virtualenv and the Poetry cache in
  bind-mounted volumes; the virtualenv lives in Poetry's virtualenvs path
  (`POETRY_VIRTUALENVS_PATH=/home/app/.venvs`), not in the project
  ([Dependencies and cache](#dependencies-and-cache), [Compose service](#compose-service)).
- **`make clients-python-checks`**, run by `make tests`
  ([Makefile targets and scripts](#makefile-targets-and-scripts)).
- **ruff** lints and formats, **mypy `--strict`** with `django-stubs` type-checks, and the package
  ships **`py.typed`**, all configured in `clients/python/pyproject.toml`
  ([Lint and types](#lint-and-types)).

## Development environment

The image runs the house Python version, 3.12, and the floor is 3.11
([packaging.md](packaging.md#python-versions)).

The image must provide a pinned Poetry 2, which manages the development dependencies;
`darthjee/python:0.2.0` ships `pipenv`, not Poetry
([packaging.md](packaging.md#development-dependencies-and-lock)).

### Image

**Decision:** the stock **`darthjee/django:0.2.0`**, used as is: no Dockerfile under
`dockerfiles/`, no image build or push target, no image version variable. This follows the Node
clients, which have no image of their own and run the stock `darthjee/node:0.2.1`.

- Facts checked on 2026-12-02: Python 3.12.16, **Poetry 2.5.1** (`poetry-core` 2.5.0), Debian 12,
  user `app` (uid 1000, home `/home/app`), published for `amd64` and `arm64`.
- Despite its name, it is a generic Poetry-based Python image: **Django is not installed**. The
  [`django` extra](packaging.md#extras) is installed by Poetry like any other dependency. Majora
  uses the same image line.
- Poetry is **pinned through the image tag** (2.5.1 in `0.2.0`), which meets the pinned Poetry 2
  requirement above.
- The tag follows the house version ([packaging.md](packaging.md#python-versions)): when the house
  images move, the tag moves with them.
- The CI counterpart of this image, used by the house-version CI job, is
  `darthjee/circleci_django:0.2.0` (decided by #281, [testing.md > Images](testing.md#images)).

**Rejected:**

- A project image, `dockerfiles/python_pidgey-base/` (`FROM darthjee/python:0.2.0` plus a pinned
  `pip install poetry==...`), and so any folder for the client under `dockerfiles/`: one more image
  to build, push and version for what `darthjee/django` already ships. Reconsidered if the house
  Poetry image stops tracking the house Python version.
- Baking the dependencies into an image with the `poetry_builder.sh` of `darthjee/scripts` (the
  pattern of `vite_pidgey`): every `poetry.lock` change would need an image rebuild, and the Node
  clients do not do this either.
- `darthjee/python:0.2.0` as is: same Python and user, but it ships no Poetry.
- The official `python:3.12-slim` plus Poetry: not a house image, runs as root, and Poetry is
  unpinned unless pinned by hand.

### Dependencies and cache

**Decision:** Poetry's virtualenv lives in Poetry's virtualenvs path
(`POETRY_VIRTUALENVS_PATH=/home/app/.venvs`, with `POETRY_VIRTUALENVS_IN_PROJECT` unset), not in
the project, and is kept in a bind-mounted volume, as `node_modules` is for the Node clients.

| Host folder | Container path | Holds |
| --- | --- | --- |
| `docker_volumes/clients_python_venv` | `/home/app/.venvs` | The virtualenv, in a subfolder named by Poetry. |
| `docker_volumes/clients_python_poetry_cache` | `/home/app/.cache/pypoetry` | Poetry's download cache, so a recreated virtualenv does not download everything again. |

- Both host folders hold a committed `.gitkeep`, as the existing `docker_volumes/` folders do;
  their content is git-ignored. `clients/python/.venv` is not used.
- **Why the virtualenv is outside the project:** with an in-project virtualenv mounted as a volume,
  the first `poetry sync` wipes the mounted folder and deletes its committed `.gitkeep` (checked on
  2026-12-12, Poetry 2.5.1). In Poetry's virtualenvs path, Poetry writes a named subfolder and the
  volume's `.gitkeep` stays.
- The checks start with **`poetry check --lock`**, then **`poetry sync`**.
- **Why:** the install is frozen (a stale lock fails the checks,
  [packaging.md](packaging.md#development-dependencies-and-lock)), and `poetry sync` installs
  exactly the lock and removes anything not in it, so the virtualenv volume cannot drift from the
  lock. On a warm run it is close to a no-op.
- Everything is pinned: Python and Poetry by the image tag, the development tools by `poetry.lock`.

**Rejected:** an in-project virtualenv (`POETRY_VIRTUALENVS_IN_PROJECT=true`, so
`clients/python/.venv`, with the volume mounted there): the first `poetry sync` wipes the mounted
folder, deleting its committed `.gitkeep` (checked on 2026-12-12, Poetry 2.5.1).

### Compose service

**Decision:** a new one-off service, **`clients_python`**, next to `clients`:

```yaml
  # One-off service for the Python client under clients/python/ (see
  # docs/agents/specs/python-client/development.md). Run it with `make clients-python-checks`.
  clients_python:
    image: darthjee/django:0.2.0
    working_dir: /home/app/app
    environment:
      POETRY_VIRTUALENVS_PATH: /home/app/.venvs
    volumes:
      - ./clients:/home/app/app/clients
      - ./source/openapi:/home/app/app/source/openapi:ro
      - ./docker_volumes/clients_python_venv:/home/app/.venvs
      - ./docker_volumes/clients_python_poetry_cache:/home/app/.cache/pypoetry
```

- `source/openapi` is mounted read-only, as in `clients`, for the OpenAPI types generation and the
  contract test ([library.md](library.md#openapi-document)).
- No published port, no secrets and no `depends_on`. On the default compose network it reaches the
  integration stack as `http://integration_app` and `http://mailpit-plain:9025`; the `Makefile`
  target that needs the stack starts it, as `clients-integration` does.

**Rejected:** extending `clients`: one container cannot run both Node and Poetry without a custom
image combining the two runtimes.

### Makefile targets and scripts

**Decision:**

- **`clients/scripts/python_checks.sh`** is the single entry point of the Python checks, called
  with no argument, from any working directory, by the `Makefile` and by the CI job
  `clients_python_checks` ([testing.md](testing.md#ci)), like `clients/scripts/checks.sh`. It
  runs, in order:
  1. `poetry check --lock`;
  2. `poetry sync`;
  3. the format, lint and type checks ([Lint and types](#lint-and-types)), run from
     `clients/python`, in this order:
     1. `poetry run ruff format --check`;
     2. `poetry run ruff check`;
     3. `poetry run mypy`.

     Nothing is rewritten, and the script stops at the first failure (`set -euo pipefail`, like
     `checks.sh`). They run before the tests: they are fast and catch most mistakes.
  4. the tests and coverage (`coverage run -m pytest`, then `coverage report`,
     [testing.md](testing.md#coverage), then `coverage lcov -o coverage/lcov.info` for the Codacy
     upload, [testing.md](testing.md#coverage-upload));
  5. the changelog heading for the current `pyproject.toml` version
     ([packaging.md > Changelog](packaging.md#changelog));
  6. the build smoke check `clients/scripts/python_smoke_test.sh`
     ([testing.md](testing.md#build-smoke-check));
  7. the release script tests `clients/scripts/test/python_release_scripts_test.sh`
     ([packaging.md > Release scripts and their tests](packaging.md#release-scripts-and-their-tests)).
- It is a separate script because it runs in another image; `checks.sh` stays Node-only.
- **`make clients-python-checks`** runs
  `docker compose run --rm clients_python clients/scripts/python_checks.sh`.
- **`make tests`** calls `$(MAKE) clients-python-checks` right after `$(MAKE) clients-checks`.
- **Integration** (decided by #279, [testing.md](testing.md#integration-tests)):
  `clients/scripts/python_integration.sh` runs the tests of `clients/python/tests/integration/`
  against a real Pidgey, **inside the existing
  `clients-integration` target**, after the Node script and against the same `integration_app`
  stack. The stack starts and is prepared once, and `integration_app` is stopped whatever the
  outcome.
- No image build or push target (stock image).
- **Regenerating the lock**, with no tooling on the host:

  ```bash
  docker compose run --rm clients_python sh -c "cd clients/python && poetry lock"
  ```

- **Fixing format and lint findings**, in the same way:

  ```bash
  docker compose run --rm clients_python sh -c "cd clients/python && poetry run ruff format && poetry run ruff check --fix"
  ```

- Nothing existing changes: `clients`, `clients-checks` and the Node part of `clients-integration`
  stay as they are.

**Rejected:**

- Folding the Python checks into `clients-checks` or `checks.sh`: they run in another image.
- A separate `clients-python-integration` target: `make tests` would start and prepare the
  integration stack a second time.
- A `Makefile` target for the fix command: the Node clients have none.

### Edge cases

- **Stale lock:** `poetry check --lock` fails the checks.
- **Virtualenv drift** (a dependency removed from the lock): `poetry sync` removes it.
- **Image tag moving to a new Python minor:** Poetry creates a new subfolder in
  `docker_volumes/clients_python_venv` for the new interpreter, so no manual emptying is needed.
  The old subfolder can be deleted by hand, keeping `.gitkeep`.
- **File ownership:** the container runs as uid 1000, as the Node `clients` service does; the same
  behaviour is accepted on Linux hosts with another uid.
- **Cache folders:** ruff, mypy and pytest write `.ruff_cache/`, `.mypy_cache/` and
  `.pytest_cache/`, and coverage writes `.coverage`, under `clients/python/`. They persist between
  runs through the `clients` bind mount, which speeds up warm runs, and are git-ignored.
- **Image moving to a newer Python:** the checks still target 3.11 through ruff's
  `target-version` and mypy's `python_version`, so a newer interpreter does not let newer syntax
  or APIs in. When the floor moves (a breaking change, decided by #282,
  [packaging.md > Releases](packaging.md#versioning-and-breaking-changes)), both settings and the classifiers move together.
- **Tool upgrade bringing new findings:** the tools are pinned exactly, so new findings come only
  with a `poetry.lock` change, and that change fixes them.

## Lint and types

The linter and type checker target the floor, Python 3.11
([packaging.md](packaging.md#python-versions)).

The [OpenAPI types and contract test](library.md#openapi-document) add two development
dependencies, `datamodel-code-generator` (pinned to an exact version) and `jsonschema` (pinned),
to the Poetry group. The generated module `_types_v1.py` is compared byte for byte by the
up-to-date check, so whatever formats or lints it must keep it byte-stable.

The checks are step 3 of `python_checks.sh`
([Makefile targets and scripts](#makefile-targets-and-scripts)). The ruff and mypy behaviour
stated below was checked on 2026-12-03 on the types generated from `source/openapi/v1.json`.

### Linter and formatter

**Decision:** **ruff** for both: `ruff check` is the linter and `ruff format` the formatter. Ruff
also sorts imports (rule `I`), so the client has no isort.

- One pinned tool covers lint, format and import order.
- It is the house tool: Majora's backend runs `ruff check` with the same base configuration.
- The OpenAPI type generator can run it as its formatter ([Generated module](#generated-module)).

**Rejected:**

- black + flake8 + isort: three tools and three configurations for what ruff does alone. Majora
  does not use them either.
- pylint: slow, noisy, and its checks overlap ruff's and mypy's.
- Lint without a format check, as Majora does: formatting would drift and be argued over in
  review. The Node clients get the same consistency from their ESLint rules.

### Configuration

**Decision:** all configuration lives in `clients/python/pyproject.toml`, under `[tool.ruff]` and
`[tool.mypy]` ([Type checker](#type-checker)), in line with the pytest and coverage configuration
([testing.md](testing.md#framework-and-tools)). There is no `ruff.toml`, `mypy.ini` or
`setup.cfg`.

```toml
[tool.ruff]
line-length = 100
target-version = "py311"

[tool.ruff.lint]
select = ["E", "F", "W", "I", "B", "UP", "SIM", "C4", "PIE", "RET", "RUF", "S", "PT"]

[tool.ruff.lint.per-file-ignores]
"tests/**" = ["S101", "S105", "S106"]  # assert, placeholder tokens

[tool.ruff.lint.isort]
known-first-party = ["pidgey_client"]
```

- **Base from Majora:** `E`, `F`, `W` and `I`, `line-length = 100` and `target-version = "py311"`,
  the floor ([packaging.md](packaging.md#python-versions)).
- **Added for a published library:**
  - `B` (bugbear) and `S` (bandit, for security: token handling, `ssl`, sockets);
  - `UP` (pyupgrade), which, tied to `py311`, keeps the syntax at the floor;
  - `SIM`, `C4`, `PIE`, `RET` and `RUF` for simplifications and small correctness checks;
  - `PT` for pytest style.
- The test-only ignores allow `assert` and the `pdg_example…` placeholder tokens.
- Ruff's `target-version` keeps 3.12-only syntax, such as PEP 695 generics and the `type`
  statement, out of the client. Ruff does not flag 3.12-only standard library calls such as
  `itertools.batched`; mypy does, through `python_version`.

**Rejected** (rule sets not selected):

- `ANN`: mypy `--strict` already requires annotations.
- `D` (pydocstyle): the public API docs are carried by the README and the specs, as for the Node
  client.
- `ALL`: it drags in rules that contradict each other and changes with every ruff release.

### Type checker

**Decision:** **mypy** in `strict` mode, targeting the floor, with **`django-stubs`** and without
its mypy plugin.

```toml
[tool.mypy]
python_version = "3.11"
strict = true
files = ["src", "tests"]

[[tool.mypy.overrides]]
module = "tests.*"
disallow_untyped_defs = false
disallow_incomplete_defs = false
```

- `django-stubs` types `pidgey_client.django` against `BaseEmailBackend`, `EmailMessage` and
  `settings`. The stubs track Django's minor versions; `poetry.lock` resolves them together with
  the development `django`. `django` and `django-stubs` are always in the development group, so
  mypy always resolves `pidgey_client.django`.
- The plugin is not used because it needs a settings module
  ([testing.md](testing.md#framework-and-tools) rejects `pytest-django` for the same reason).
- **The tests are type-checked too**, as the Node clients' `tsc --checkJs` covers their specs.
  They are checked loosely: unannotated test functions are allowed. Their bodies are still checked
  (`check_untyped_defs` stays on under `strict`), so a test that misuses the public API types
  fails. This is the counterpart of the Node client's `consumer.ts` type check.

**Rejected:**

- pyright: the PyPI package downloads a Node.js runtime on its first run, so it needs the network
  inside the `clients_python` container and works around the lock.
- mypy without `strict`: a library that ships `py.typed` must type its whole public surface.
- Strict typing for the tests as well: annotating every test and fixture adds noise and catches
  nothing more.
- The `django-stubs` mypy plugin: it needs a `DJANGO_SETTINGS_MODULE`.

### Generated module

**Decision:** `datamodel-code-generator` formats `_types_v1.py` with ruff
(`--formatters ruff-check ruff-format`, reading the same `pyproject.toml`) and runs with
**`--disable-timestamp`**; the full invocation is in
[library.md > OpenAPI document](library.md#openapi-document). By default the generator writes the
generation time into the module's header, which would break the byte-for-byte up-to-date check.

- Generated this way, the module passes `ruff check` with the rule set above,
  `ruff format --check` and `mypy --strict` unchanged, so it is **not** excluded from any check.
- **Byte stability:** ruff and the generator are both pinned exactly by `poetry.lock`. A ruff
  upgrade that changes the formatting fails the up-to-date check; the module is then regenerated
  in the same change, as for a `/v1` document change.

**Rejected:**

- The generator's default formatters, black and isort: they format differently from ruff, so the
  module would fail `ruff format --check` unless excluded. (The generator still installs black and
  isort as its own dependencies. They are never run, and this is accepted.)
- Excluding the module from ruff and mypy: unneeded, and it would let generated types that break
  strict mode slip through.

### `py.typed`

**Decision:** the package **ships `py.typed`** (PEP 561), an empty file at
`src/pidgey_client/py.typed`.

- poetry-core includes it in the wheel and the sdist because it is inside the package folder. It
  is listed in the committed `clients/python/wheel-files.txt` and `sdist-files.txt`, so the
  [build smoke check](testing.md#build-smoke-check) fails if it goes missing.
- Consumers such as Majora get the `TypedDict` results and the `PidgeyError` types in their type
  checkers. This is the counterpart of the `.d.ts` declarations shipped by `pidgey-client`.

**Rejected:**

- No marker: consumers would see the package as untyped.
- A separate `pidgey-client-stubs` package: the source is already typed inline.

### Scope of the checks

**Decision:** ruff covers everything under `clients/python/` (`src/`, `tests/` and any helper
module). The virtualenv is outside the project. mypy covers `src/` and `tests/`.

- The shell scripts under `clients/scripts/` are out of scope, as they are for the Node clients.
- Every CI version job runs the same `python_checks.sh`, so it gets these checks on its own Python
  version with no extra step. The type checker still targets 3.11 through `python_version`.
- **Security:** the bandit rules (`S`) run on the client's own code. Every tool is pinned and runs
  offline from the virtualenv.
- **Performance:** ruff takes milliseconds; on a warm cache, mypy over a small package takes
  seconds. `make tests` gets no noticeably slower.

### Development dependencies

**Decision:** `ruff`, `mypy` and `django-stubs` join the Poetry development group, each pinned
exactly by `poetry.lock`. `datamodel-code-generator` and `jsonschema` are decided with the
[OpenAPI document](library.md#openapi-document).
