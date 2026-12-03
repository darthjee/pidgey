# Write the Lint and types decisions in development.md

Transcribe the issue's **Solution** subsections into
`docs/agents/specs/python-client/development.md`, replacing the `**Pending decision** (#280)`
marker of `## Lint and types`.

1. **`## Decided`** (top of the file): add a bullet summarising the decision, linking to
   [Lint and types](#lint-and-types). Content: ruff for lint and format, mypy `--strict` with
   `django-stubs`, `py.typed` shipped, all configured in `clients/python/pyproject.toml`.
2. **`### Makefile targets and scripts`**: replace step 3 of the `python_checks.sh` list
   ("the lint, format and type checks (pending, #280 …)") with the three check-only commands, in
   this order, run from `clients/python`:
   1. `poetry run ruff format --check`;
   2. `poetry run ruff check`;
   3. `poetry run mypy`.

   Say that nothing is rewritten and that the script stops at the first failure. Add the fix
   command next to the lock regeneration one:

   ```bash
   docker compose run --rm clients_python sh -c "cd clients/python && poetry run ruff format && poetry run ruff check --fix"
   ```

   Add a bullet to the **Rejected** list: a `Makefile` fix target, since the Node clients have
   none.
3. **`### Edge cases`**: add bullets for:
   - `.ruff_cache/` and `.mypy_cache/` under `clients/python/`: they persist through the bind
     mount and are git-ignored, next to `.venv`;
   - the image moving to a newer Python: the checks still target 3.11 through `target-version`
     and `python_version`;
   - a tool upgrade bringing new findings: they come only with a `poetry.lock` change, which
     fixes them.
4. **`## Lint and types`**: keep the two existing paragraphs (floor target; generator and
   `jsonschema` byte-stability). Replace the marker with these subsections, each with
   `**Decision:**` and `**Rejected:**`:
   - **Linter and formatter**: ruff for both; import sorting through rule `I`. Rejected:
     black + flake8 + isort, pylint, and lint with no format check.
   - **Configuration**: the `[tool.ruff]` TOML block from the issue (line length 100,
     `py311`, the selected rules, the test-only ignores, `known-first-party`). Say which part is
     Majora's base and which part is added. Note `ANN`, `D` and `ALL` as not selected, with
     their reasons. There is no `ruff.toml`, `mypy.ini` or `setup.cfg`.
   - **Type checker**: the `[tool.mypy]` TOML block from the issue. Cover:
     - `django-stubs` without its plugin;
     - the tests checked loosely, while their bodies are still checked;
     - the parity with Node's `tsc --checkJs` on specs and `consumer.ts`.

     Rejected: pyright (it downloads a Node runtime), non-strict mypy, strict typing for the
     tests, and the `django-stubs` plugin.
   - **Generated module**: `datamodel-code-generator` runs with
     `--formatters ruff-check ruff-format` and `--disable-timestamp`. The module passes every
     check unchanged and is not excluded. A ruff upgrade that changes the formatting means
     regenerating the module in the same change. Link to
     [library.md > OpenAPI document](library.md#openapi-document) for the full invocation.
     Rejected: the default black + isort formatters, and excluding the module.
   - **`py.typed`**: shipped at `src/pidgey_client/py.typed` and listed in `wheel-files.txt`
     and `sdist-files.txt` ([testing.md > Build smoke check](testing.md#build-smoke-check)).
     Rejected: no marker, and a stubs package.
   - **Scope of the checks**:
     - ruff covers all of `clients/python/`;
     - mypy covers `src/` and `tests/`;
     - the shell scripts under `clients/scripts/` are out of scope;
     - every CI version job runs the same script, and the type checker still targets 3.11.
   - **Development dependencies**: `ruff`, `mypy` and `django-stubs` join the Poetry group,
     pinned exactly by `poetry.lock`.

## Files to Change

- `docs/agents/specs/python-client/development.md`: `## Decided`,
  `### Makefile targets and scripts`, `### Edge cases`, and `## Lint and types`, which replaces
  the #280 marker.
