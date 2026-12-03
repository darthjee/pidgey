# Issue: Enhance the Python client specs: lint

## Description

Enhancement sub-issue of epic #271: decide **the lint** for the Python client and record the decision in its specs.

- Parent epic: #271 ("Create and publish a Python client for Pidgey").
- Depends on: the *Write the Python client specs* sub-issue of #271.
- Docs only. It edits these spec files under `docs/agents/specs/python-client/`:
  - `development.md`, the main target;
  - `library.md`, for the generator flags;
  - `packaging.md`, for the locked development tools;
  - `testing.md`, for a pointer.

  It also replaces only this sub-issue's **Pending decision** markers and pointers in the hub `docs/agents/specs/python-client.md`. No code, CI or agent change.
- Owner: `product-owner`.

## Problem

Linting, formatting and type checking for the Python client are undecided, and so is whether the package ships `py.typed`. The Node client runs ESLint and `tsc --checkJs` and ships `.d.ts` types.

The OpenAPI type generator also writes a timestamp into the header of `_types_v1.py` by default. That would break the byte-for-byte up-to-date check the specs already rely on.

## Expected Behavior

- `development.md > Lint and types` replaces its **Pending decision** marker. It now states:
  - **ruff** as the linter and formatter;
  - **mypy `--strict`** with `django-stubs` as the type checker, with the tests checked loosely;
  - the rule set and configuration, in `pyproject.toml`, targeting 3.11;
  - that the package ships **`py.typed`**.

  The rejected alternatives are recorded with their reasons, as `docs/agents/clients.md` does for the Node client.
- Step 3 of `clients/scripts/python_checks.sh` in `development.md` lists `ruff format --check`, `ruff check` and `mypy`, run by `make tests` and CI through that script. The fix command is documented next to the lock regeneration command.
- `library.md > OpenAPI document` gives the generator invocation `--formatters ruff-check ruff-format` and `--disable-timestamp`.
- `packaging.md`'s "Locked development tools (#280)" item names `ruff`, `mypy` and `django-stubs`.
- `testing.md` points to the decision instead of saying it is open.
- `py.typed` is listed in the expected-file lists the specs describe.
- `.ruff_cache/` and `.mypy_cache/` are named as git-ignored.
- The hub `docs/agents/specs/python-client.md` no longer lists the #280 row or the #280 constraint pointer as pending.

## Solution

Decided answers for the pending marker in
[development.md > Lint and types](../specs/python-client/development.md#lint-and-types). They were
checked on 2026-12-03 in a scratch environment with `datamodel-code-generator` 0.107.0, ruff 0.17.6,
mypy 2.4.1, Django 6.1.4 and `django-stubs` 6.1.2, run on the real `source/openapi/v1.json`.

### Linter and formatter: ruff, for both

- **`ruff check`** is the linter and **`ruff format`** is the formatter. Ruff also sorts imports
  (rule `I`), so the client has no isort.
- **Why:** one pinned tool covers lint, format and import order. It is the house tool: Majora's
  backend runs `ruff check` with the same base configuration. It is also a formatter the
  OpenAPI type generator can run (see [Generated module](#generated-module-_types_v1py)).
- **Rejected:**
  - black + flake8 + isort: three tools and three configurations for what ruff does alone.
    Majora does not use them either.
  - pylint: slow, noisy, and its checks overlap ruff's and mypy's.
  - Lint without a format check, as Majora does: formatting would then drift and be argued over
    in review. The Node clients get the same consistency from their ESLint rules.

### Rule set and configuration

All configuration lives in `clients/python/pyproject.toml`, under `[tool.ruff]` and `[tool.mypy]`,
in line with the pytest and coverage configuration ([testing.md](../specs/python-client/testing.md#framework-and-tools)).
There is no `ruff.toml`, `mypy.ini` or `setup.cfg`.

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
  the floor ([packaging.md](../specs/python-client/packaging.md#python-versions)).
- **Added for a published library:**
  - `B` (bugbear) and `S` (bandit, for security: token handling, `ssl`, sockets);
  - `UP` (pyupgrade), which, tied to `py311`, keeps the syntax at the floor;
  - `SIM`, `C4`, `PIE`, `RET` and `RUF` for simplifications and small correctness checks;
  - `PT` for pytest style.
- **Not selected:**
  - `ANN`: mypy `--strict` already requires annotations.
  - `D` (pydocstyle): public API docs are carried by the README and the specs, as for the Node
    client.
  - `ALL`: it drags in rules that contradict each other and changes with every ruff release.
- The test-only ignores allow `assert` and the `pdg_example…` placeholder tokens.
- Ruff's `target-version` keeps 3.12-only syntax, such as PEP 695 generics and the `type`
  statement, out of the client. Ruff does not flag 3.12-only standard library calls such as
  `itertools.batched`; mypy does, through `python_version` (below).

### Type checker: mypy --strict, with django-stubs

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

- **mypy**, in `strict` mode, targeting the floor (`python_version = "3.11"`).
- **`django-stubs`**, without its mypy plugin, types `pidgey_client.django` against
  `BaseEmailBackend`, `EmailMessage` and `settings`. The plugin is not used because it needs a
  settings module ([testing.md](../specs/python-client/testing.md#framework-and-tools) rejects
  `pytest-django` for the same reason). The stubs track Django's minor versions; `poetry.lock`
  resolves them together with the development `django`.
- **The tests are type-checked too**, as the Node clients' `tsc --checkJs` covers their specs.
  They are checked loosely (unannotated test functions are allowed). Their bodies are still
  checked (`check_untyped_defs` stays on under `strict`), so a test that misuses the public API
  types fails. This is the counterpart of the Node client's `consumer.ts` type check.
- **Rejected:**
  - pyright: the PyPI package downloads a Node.js runtime on its first run, so it needs the
    network inside the `clients_python` container and works around the lock.
  - mypy without `strict`: a library that ships `py.typed` must type its whole public surface.
  - Strict typing for the tests as well: annotating every test and fixture adds noise and
    catches nothing more.
  - Running the `django-stubs` mypy plugin: it needs a `DJANGO_SETTINGS_MODULE`.

### Generated module `_types_v1.py`

- The generator formats its own output with ruff:
  `--formatters ruff-check ruff-format`. It reads the same `pyproject.toml`.
- It also needs **`--disable-timestamp`**. By default the generator writes the generation time
  into the module's header, which would break the byte-for-byte up-to-date check. The generator
  invocation in [library.md > OpenAPI document](../specs/python-client/library.md#openapi-document)
  gains both flags.
- **Checked:** generated this way from `source/openapi/v1.json`, the module passes `ruff check`
  with the rule set above, `ruff format --check` and `mypy --strict` with no change. So it is
  **not** excluded from any check.
- **Byte stability:** both ruff and the generator are pinned exactly by `poetry.lock`. A ruff
  upgrade that changes the formatting fails the up-to-date check; the module is then regenerated
  in the same change, as for a `/v1` document change.
- **Rejected:**
  - The generator's default formatters, black and isort: they format differently from ruff, so
    the module would fail `ruff format --check` unless excluded. (The generator still installs
    black and isort as its own dependencies today. They are never run, and this is accepted.)
  - Excluding the module from ruff and mypy: unneeded, and it would let generated types that
    break strict mode slip through.

### `py.typed`

- **The package ships `py.typed`** (PEP 561), at `src/pidgey_client/py.typed`, an empty file.
- poetry-core includes it in the wheel and the sdist because it is inside the package folder.
  It is listed in the committed `clients/python/wheel-files.txt` and `sdist-files.txt`, so the
  [build smoke check](../specs/python-client/testing.md#build-smoke-check) fails if it goes missing.
- **Why:** consumers such as Majora get the `TypedDict` results and the `PidgeyError` types in
  their type checkers. This is the counterpart of the `.d.ts` declarations shipped by
  `pidgey-client`.
- **Rejected:** no marker (consumers would see the package as untyped), or a separate
  `pidgey-client-stubs` package (the source is already typed inline).

### Where the checks run

The pending step 3 of `clients/scripts/python_checks.sh`
([Makefile targets and scripts](../specs/python-client/development.md#makefile-targets-and-scripts))
becomes, in this order, from `clients/python`:

1. `poetry run ruff format --check`
2. `poetry run ruff check`
3. `poetry run mypy`

- **Check-only modes:** nothing is rewritten in CI or by `make tests`. The script keeps
  `set -euo pipefail`, so the first failing step stops the checks, like `checks.sh`.
- They run before the tests: they are fast and they catch most mistakes.
- **No fix target in the `Makefile`.** The Node clients have none either. The fix command is
  documented next to the lock regeneration command:

  ```bash
  docker compose run --rm clients_python sh -c "cd clients/python && poetry run ruff format && poetry run ruff check --fix"
  ```

- **What is checked:**
  - ruff: everything under `clients/python/` (`src/`, `tests/`, and any helper modules), with
    `.venv` excluded by default;
  - mypy: `src/` and `tests/`.
  - The shell scripts under `clients/scripts/` are out of scope, as they are for the Node
    clients.
- The CI jobs (#281) run the same script, so they get these checks with no extra step. Each
  matrix job runs them on its own Python version. The type checker still targets 3.11 through
  `python_version`.

### Development dependencies

Added to the Poetry development group, each pinned exactly by `poetry.lock`:

- `ruff`;
- `mypy`;
- `django-stubs`.

`datamodel-code-generator` and `jsonschema` are already decided
([library.md](../specs/python-client/library.md#openapi-document)). This answers
"**Locked development tools** (#280)" in
[packaging.md](../specs/python-client/packaging.md#constraints-handed-on).

### Edge cases

- **Cache folders:** ruff and mypy write `.ruff_cache/` and `.mypy_cache/` under
  `clients/python/`. The `clients` folder is bind-mounted, so they persist between runs and speed
  up warm runs. Both are git-ignored, next to `.venv`.
- **Image moving to a new Python minor:** the checks still target 3.11 through `target-version` and
  `python_version`, so a newer interpreter in the image does not let newer syntax or APIs in.
  When the floor moves (#282), all three settings and the classifiers move together.
- **Ruff or mypy upgrade adding new findings:** the tools are pinned exactly, so new findings
  appear only when a change set upgrades them in `poetry.lock`, and that change set fixes them.
- **Django absent:** it cannot happen in the checks. `django` and `django-stubs` are always in the
  development group, so mypy always resolves `pidgey_client.django`.

### Scope, compatibility, security, performance

- **Scope:** docs only, as stated above. The spec files touched are:
  - `development.md`: the Lint and types section replaces the pending marker, and step 3 of
    the script and the fix command are added;
  - `library.md`: the generator flags;
  - `packaging.md`: the locked development tools;
  - `testing.md`: a pointer to this section.

  The hub drops its #280 row and the #280 constraint pointer. No code, CI or agent change.
- **Backward compatibility:** none affected. Nothing is built or released yet, and the Node
  checks do not change.
- **Security:** bandit rules (`S`) run on the client's own code. Every tool is pinned and runs
  offline from the virtualenv. pyright was rejected partly because it downloads a runtime.
- **Performance:** ruff takes milliseconds. On a warm cache, mypy over a small package takes
  seconds. `make tests` gets no noticeably slower.
- **Testing strategy:** the checks are verified by running them. When the client is built, the
  implementing issue runs `make clients-python-checks` and the build smoke check, which proves
  `py.typed` ships.

## Benefits

- One pinned tool, ruff, handles lint, format and import order, matching the house Python project (Majora).
- Consumers get a fully typed package, the counterpart of the Node client's `.d.ts` declarations.
- The generated types go through the same checks with no exclusion, and they stay byte-stable.
- `make tests` stays the single local gate, and gets no noticeably slower.
