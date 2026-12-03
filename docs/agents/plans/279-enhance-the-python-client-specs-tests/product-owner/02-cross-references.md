# Update the cross-references in the other spec files

Every other mention of #279 as pending becomes a link to the decision.

- `docs/agents/specs/python-client.md` (hub):
  - remove the `#279` row of the `## Pending decisions` table;
  - in the paragraph listing the constraints #276 handed on, say the required test cases are
    decided (#279, link to `python-client/testing.md#tests`);
  - in `## Files`, extend the `testing.md` row to name the layout, the local test server and the
    expected-file lists.
- `docs/agents/specs/python-client/development.md`:
  - step 4 of `python_checks.sh` becomes "the tests and coverage (`coverage run -m pytest`, then
    `coverage report`), then the build smoke check `clients/scripts/python_smoke_test.sh`", linking
    to `testing.md#coverage` and `testing.md#build-smoke-check`;
  - the **Integration** bullet drops "only if #279 decides…": `python_integration.sh` runs the
    tests of `clients/python/tests/integration/` (link to `testing.md#integration-tests`), and the
    Makefile line it implies is still the `clients-integration` target's;
  - in `## Lint and types`, mention that the test sources (`tests/`) are linted and type-checked
    by whatever #280 picks (no decision, just the scope), only if it reads naturally; otherwise
    leave that section untouched.
- `docs/agents/specs/python-client/packaging.md > Constraints handed on`:
  - **Tests** item: "(decided by #279, …)" with the framework and server named (pytest,
    `http.server` in a thread);
  - **Build smoke check** item: decided by #279, naming `python_smoke_test.sh`, the offline
    `--no-index` install, the sdist rebuild and the two committed file lists;
  - `### Development dependencies and lock`: add a line listing the test tools in the Poetry
    group (`pytest`, `coverage`, `pytest-timeout`, `trustme`, `django`, `poetry-core`), linking to
    `testing.md#framework-and-tools`.
- `docs/agents/specs/python-client/library.md`, the **Contract test** bullet: "the framework is
  #279's" becomes a link to the decided pytest suite (`testing.md#framework-and-tools`).
- `docs/agents/specs/python-client/django.md`:
  - the bullet "the test framework and the CI jobs are #279's and #281's" says the framework is
    decided (link to `testing.md#django-test-setup`) and only the CI jobs stay #281's;
  - `### Testing`: the "handed to #279" wording becomes "decided in testing.md"; the
    "without Django" bullet links to `testing.md#build-smoke-check`.
- `docs/agents/specs.md`: the python-client row says open decisions are owned by "#273–#284";
  leave it unless it lists #279 individually.

## Files to Change

- `docs/agents/specs/python-client.md` — pending table row, constraints paragraph, Files table.
- `docs/agents/specs/python-client/development.md` — `python_checks.sh` step 4, Integration bullet.
- `docs/agents/specs/python-client/packaging.md` — Constraints handed on (Tests, Build smoke
  check), development dependencies.
- `docs/agents/specs/python-client/library.md` — Contract test bullet.
- `docs/agents/specs/python-client/django.md` — scope bullet and `### Testing`.
