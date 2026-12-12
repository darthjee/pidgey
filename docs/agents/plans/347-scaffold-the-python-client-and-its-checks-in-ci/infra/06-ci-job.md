# CI job clients_python_checks

Add the job and its workflow placement to `.circleci/config.yml`, as in testing.md > CI (Job, Images, Workflow placement, Coverage upload).

- **Job** `clients_python_checks`, next to `clients_checks`, with a `python_image` string parameter and `docker: - image: << parameters.python_image >>`. Add a comment block like the one above `clients_checks`: the floor, house and newest versions, and coverage uploaded from the house image only. Steps:
  1. `checkout`;
  2. `run: clients/scripts/python_checks.sh` (name "Python client checks");
  3. "Working tree unchanged": the same command as `clients_checks` (`git status --porcelain` is empty);
  4. `when: equal: [darthjee/circleci_django:0.2.0, << parameters.python_image >>]` → `upload_codacy_coverage` with `report: clients/python/coverage/lcov.info`, `prefix: clients/python`.
- **Workflow:** `clients_python_checks` with `filters: *all_tags`, no `requires`, and `matrix: parameters: python_image: [cimg/python:3.11.18, darthjee/circleci_django:0.2.0, cimg/python:3.15.2]`.
- `coverage_final.requires` gains `clients_python_checks`.
- `clients_integration.requires` gains `clients_python_checks` (its steps and volumes do not change: row 7).
- The `release_checks` anchor gains `clients_python_checks`.
- No context and no new secret: the Codacy token is the existing project variable.
- Validate with `circleci config validate` before pushing. If the CLI is unavailable, say so in the PR. Then check the PR's pipeline: three green instances, and exactly one partial Codacy upload, from the 3.12 instance.

## Files to Change
- `.circleci/config.yml` — new job, matrix entry, `requires` of `coverage_final` and `clients_integration`, `release_checks` anchor.
