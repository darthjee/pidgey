# Infra Plan: Hide TESTPYPI_API_TOKEN during the pidgey production PyPI release

Main plan: [plan.md](plan.md)

## Overview
The `python_publish` job unsets `PYPI_API_TOKEN` for TestPyPI (#426) but keeps
`TESTPYPI_API_TOKEN` for PyPI.

## Context
`clients/scripts/python_release_publish.sh` fails when the other index's token variable is set,
even to an empty value. The script is not changed.

## Implementation Steps

### Step 1 — Unset the TestPyPI token for the PyPI publish
In the `Publish to << parameters.index >>` step, add an `unset TESTPYPI_API_TOKEN` guarded by
`<< parameters.index >>` being `pypi`, next to the existing TestPyPI guard and before the script
call. Keep the `if ... fi` form and rewrite the comment to cover both directions.

### Step 2 — Update the docs
Describe both directions wherever only the TestPyPI one is described: the job table and the publish
job bullet in `pipeline.md`, and the publish mechanism, publish script and release jobs text in
`python.md`.

## Files to Change
- `.circleci/config.yml` — the guard and comment in the publish step
- `docs/agents/deployment/pipeline.md` — `python_publish_pypi` row and publish job description
- `docs/agents/clients/python.md` — token handling text

## CI Checks
- `.circleci/config.yml`: `circleci config validate`, if the CircleCI CLI is installed. The publish
  jobs run only on `pidgey-client-python-vX.Y.Z` tags, so a PR build does not exercise them.

## Notes
- `docs/agents/deployment/variables.md` says `CODACY_PROJECT_TOKEN` is the only project-level
  variable. If a PyPI token is really set at project level in CircleCI, it is visible to other jobs
  too; moving it into its context is worth considering outside this issue.
