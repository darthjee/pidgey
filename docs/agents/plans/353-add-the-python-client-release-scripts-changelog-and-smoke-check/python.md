# Python Plan: Add the Python client release scripts, changelog and smoke check

Main plan: [plan.md](plan.md)

## Shared contracts

This agent produces the **files in `clients/python/`** contract of [plan.md](plan.md#shared-contracts): the `release` group with `twine`, `poetry-core` in the dev group, `CHANGELOG.md`, `wheel-files.txt` and `sdist-files.txt`. Infra's scripts read all of them.

## Implementation Steps

### Step 1: Dependency groups

In `clients/python/pyproject.toml`:

- Add `[tool.poetry.group.release]` with `optional = true`, and `[tool.poetry.group.release.dependencies]` with `twine` pinned to the newest release (`==`). Being optional, the plain `poetry sync` of `python_checks.sh` does not install it. The release jobs (#354) run `poetry sync --only release`.
- Add `poetry-core` to `[tool.poetry.group.dev.dependencies]`, pinned (`==`) to a version inside `>=2.0,<3`. Prefer the version Poetry 2.5.1 bundles, so `poetry build` and the sdist rebuild use the same backend. The smoke check needs it for `pip wheel --no-build-isolation`.
- Regenerate `poetry.lock` (`poetry lock`), and check that `poetry check --lock` passes on all three CI Python versions (twine's own markers must resolve on 3.11 to 3.15).

### Step 2: Changelog and expected-file lists

- Create `clients/python/CHANGELOG.md` in the format of `clients/nodejs/CHANGELOG.md`:
  - a title and the same intro, with the link pointing to [packaging.md > Versioning and breaking changes](../../docs/agents/specs/python-client/packaging.md#versioning-and-breaking-changes);
  - an empty `## Unreleased` heading;
  - `## 0.0.0 - 2026-12-12`, one line saying it is the name-reservation placeholder (#348), yanked on PyPI, with no code.
- Generate `clients/python/wheel-files.txt` and `clients/python/sdist-files.txt` with the one-liner the product-owner documents in `docs/agents/clients/python.md`. Both must include the `py.typed` marker (`pidgey_client/py.typed`, `src/pidgey_client/py.typed`). Check by hand that no test, coverage, cache or `CHANGELOG.md` entry slipped into the wheel.
  - Whether `CHANGELOG.md` ends up in the sdist follows what Poetry ships by default; the spec leaves it to the list.
  - The `.dist-info` entries of the wheel carry the version (`pidgey_client-0.0.0.dist-info/...`). Coordinate with infra: the smoke check normalises `pidgey_client-<version>` to a fixed token in both lists (for example `pidgey_client-VERSION.dist-info/METADATA`), so a version bump needs no list change. Write the lists in that normalised form.

## Files to Change

- `clients/python/pyproject.toml`: the `release` group (twine) and the dev `poetry-core` pin.
- `clients/python/poetry.lock`: regenerated.
- `clients/python/CHANGELOG.md`: new.
- `clients/python/wheel-files.txt`: new.
- `clients/python/sdist-files.txt`: new.

## CI Checks

- `clients/python`: `make clients-python-checks` (CI job: `clients_python_checks`, on 3.11, 3.12 and 3.15).

## Notes

- The issue says "`python` for their tests", but `test/python_release_scripts_test.sh` lives under `clients/scripts/`, which only `infra` may edit. Infra writes it. This agent reviews the scenarios against the client's packaging if asked.
- The lists depend on the normalisation infra's `python_smoke_test.sh` applies. Agree on the exact token before committing them, or regenerate them once the script lands.
