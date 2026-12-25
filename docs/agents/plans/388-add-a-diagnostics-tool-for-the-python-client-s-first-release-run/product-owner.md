# Product Owner Plan: Add a diagnostics tool for the Python client's first release run

Main plan: [plan.md](plan.md)

## Shared contracts

Document the usage, sections, states and exit codes listed in
[plan.md](plan.md#shared-contracts), as `infra` builds them.

## Implementation Steps

### Step 1 — Document the status script

In the "Release scripts" section: add rows for `python_release_status.sh` and its test, a short
subsection with what it reports, its requirements and exit codes, and say that the served-files
comparison now lives in `python_release_lib.sh`. In "Release script tests", note that the status
tests also fake `git`.

## Files to Change
- `docs/agents/clients/python.md` — the changes above

## Notes
- Write it from the merged behaviour of the script, after `infra` is done.
