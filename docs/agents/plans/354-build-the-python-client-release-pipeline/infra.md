# Infra Plan: Build the Python client release pipeline

Main plan: [plan.md](plan.md)

## Shared contracts

- **Executor:** `python-release`, image `darthjee/circleci_django:0.2.0@sha256:<multi-arch index digest>`, user `circleci`, shared by all three jobs.
- **Tag filter anchor:** `python_client_tags` (`/^pidgey-client-python-v\d+\.\d+\.\d+$/`, `branches: ignore: /.*/`).
- **Jobs:** `python_release_build` (no context, `requires: *release_checks`), `python_publish_testpypi` (context `pidgey-testpypi`, requires the build), `python_publish_pypi` (context `pidgey-pypi`, requires the TestPyPI job). The exact commands are in [plan.md](plan.md#shared-contracts).
- **Scripts consumed (from #353):** `python_release_build.sh <tag> <out_dir>` and `python_release_publish.sh [--dry-run] --index testpypi|pypi <tag> <dist_dir>`. The publish script reads `TESTPYPI_API_TOKEN` or `PYPI_API_TOKEN`, refuses if the other one is present, unsets the token for the rebuild, and handles "already served" and partial uploads.

## Steps

- [01 — Executor and tag filter](infra/01-executor-and-tag-filter.md)
- [02 — Release jobs and workflow entries](infra/02-release-jobs-and-workflow.md)
- [03 — Verify locally](infra/03-verify-locally.md)

## CI Checks

- `.circleci/config.yml`: `circleci config validate` (or `circleci config process`). The new jobs never run on a branch pipeline.
- `clients/scripts/`: `make clients-python-checks`, which runs `python_checks.sh`, including #353's `test/python_release_scripts_test.sh` (CI job: `clients_python_checks`).

## Notes

- Hard prerequisite: #353 merged (the scripts, the `release` Poetry group with `twine`, `CHANGELOG.md`, the expected-file lists). If the scripts' real interface differs from the contract above, follow the scripts and tell the coordinator so the docs match.
- No secret is needed or available to agents. The contexts are created and restricted by the maintainer in #355.
- `release_checks`, `client_tags`, `cli_tags` and `deploy_tags` stay unchanged.
