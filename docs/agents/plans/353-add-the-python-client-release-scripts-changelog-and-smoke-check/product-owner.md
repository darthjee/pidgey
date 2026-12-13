# Product-owner Plan: Add the Python client release scripts, changelog and smoke check

Main plan: [plan.md](plan.md)

## Shared contracts

This agent produces the **token variables** and **partial-upload rule** contracts of [plan.md](plan.md#shared-contracts), word for word. Infra implements them, and #354 relies on them.

## Implementation Steps

### Step 1: Write the #354 decisions into the spec

In `docs/agents/specs/python-client/packaging.md`:

- **Publish mechanism:** name the variables (`TESTPYPI_API_TOKEN` in context `pidgey-testpypi`, `PYPI_API_TOKEN` in context `pidgey-pypi`). The publish script reads only the selected index's variable and refuses if the other one is present.
- **Trigger and job chain:** in steps 2 and 3, replace "If the version is already on TestPyPI/PyPI, it ends as a no-op" with the partial-upload rule:
  - compare the index's files for the version (JSON API `urls`, with `sha256`) with `dist/`;
  - a no-op only when every file is served with the same digest;
  - upload the missing ones with `twine upload --skip-existing` when some are served;
  - fail on a digest mismatch or on a served file that `dist/` lacks.
  Add a "Why" line: otherwise a wheel-only partial upload is skipped forever on rerun.
- **Release scripts and their tests:** update the `python_release_publish.sh` row to match, and add the partial, digest-mismatch, extra-served-file and wait-timeout cases to the `test/python_release_scripts_test.sh` row.
- Record that `twine` is called from `PATH`, and that the wait bound is overridable for the tests (`PYTHON_RELEASE_WAIT_INTERVAL`, `PYTHON_RELEASE_WAIT_TIMEOUT`).

If the hub (`docs/agents/specs/python-client.md`) summarises the release flow, keep its line consistent. Do not touch the executor **Pending decision**: #354 owns it.

### Step 2: Document the expected-file lists and the release checks

In `docs/agents/clients/python.md`:

- **`## Checks`:** add the three new steps of `python_checks.sh` after the LCOV report:
  1. the changelog heading for the current `pyproject.toml` version;
  2. the build smoke check;
  3. the release script tests.
  Add `poetry-core` to the development dependencies table: the smoke check builds a wheel from the sdist without build isolation.
- **New `## Package contents` section**, mirroring `nodejs.md`'s "Pack check":
  - what `wheel-files.txt` and `sdist-files.txt` hold;
  - that the release build compares them too;
  - the one-liner that regenerates them from `clients/python/`. It must give the same output as the smoke check's listing (python's `CHANGELOG`/lists step uses it). Use something like `poetry build -o /tmp/d && python3 -c 'import zipfile,sys;print("\n".join(sorted(zipfile.ZipFile(sys.argv[1]).namelist())))' /tmp/d/*.whl | LC_ALL=C sort > wheel-files.txt`, plus the tar equivalent with the prefix stripped.
  - Review the diff by hand, and narrow the package contents rather than accept an unexpected file.

## Files to Change

- `docs/agents/specs/python-client/packaging.md`: the token names, the partial-upload rule, and the script table rows.
- `docs/agents/specs/python-client.md`: only if its release summary contradicts the new rule.
- `docs/agents/clients/python.md`: the checks list, the dev dependency table, and the package contents section.

## Notes

- This goes first: the issue is spec-first, and #354 relies on these lines.
- The `deployment/*.md` docs are #354's. The fold of the specs into as-built docs is #286's.
