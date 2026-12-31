# Issue: Hide TESTPYPI_API_TOKEN during the pidgey production PyPI release

## Description
The `Publish to << parameters.index >>` step in `.circleci/config.yml` was recently fixed (#426) to unset `PYPI_API_TOKEN` before a TestPyPI publish. The opposite case is not handled: the production (PyPI) publish does not remove `TESTPYPI_API_TOKEN` from the step.

## Problem
`clients/scripts/python_release_publish.sh` fails when the other index's token variable is set, even to an empty value. So if `TESTPYPI_API_TOKEN` is configured as a project-level variable, the production release fails.

## Expected Behavior
The production PyPI publish succeeds even when `TESTPYPI_API_TOKEN` is present in the job environment.

## Solution
- In the same step, unset `TESTPYPI_API_TOKEN` when `<< parameters.index >>` is `pypi`, before invoking the publish script, and update the comment above to cover both directions.
- Update `docs/agents/deployment/pipeline.md`, which describes only the TestPyPI direction of this unset.
- The publish script is unchanged: it keeps rejecting the other index's token.
