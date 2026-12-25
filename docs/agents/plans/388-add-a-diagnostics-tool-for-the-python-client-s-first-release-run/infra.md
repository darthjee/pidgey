# Infra Plan: Add a diagnostics tool for the Python client's first release run

Main plan: [plan.md](plan.md)

## Shared contracts

Produce the usage, sections, states and exit codes listed in [plan.md](plan.md#shared-contracts).
The issue holds the full behaviour and edge cases.

## Steps

- [01 — Share the served-files comparison](infra/01-share-comparison.md)
- [02 — Add the status script](infra/02-status-script.md)
- [03 — Test it and run the tests in the checks](infra/03-tests.md)

## CI Checks

- `clients/`: `make clients-python-checks` (CI job: `clients_python_checks`)

## Notes

- Step 1 edits a publish script that has never run live, just before its first run. The existing
  `python_release_scripts_test.sh` must pass **unchanged**.
- The scripts also run on a maintainer's macOS, whose `/bin/bash` is 3.2: no associative arrays or
  `mapfile`.
- Release safety rules apply: no shell tracing, `curl -q`, no token read or printed.
- Do not run `poetry` or `pip` on the host; use the `clients_python` compose service.
