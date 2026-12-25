# infra Plan: Add the release script entrypoint, arguments and help

Main plan: [plan.md](plan.md)

## Shared contracts
A repeated target flag: `<flag> given more than once. See --help.`, exit `2`.

Spec: [Release Script (spec)](docs/agents/specs/release-script.md)
Spec revision: `sha256:cb9e9109315e3a2a199cc1d3290ab8cebf1423c78562512b4e276ae21a803a36`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Entrypoint and argument parsing
Add `scripts/release.sh` (executable, `set -euo pipefail`, `SCRIPT_DIR`/`ROOT` as in `bump-version.sh`) and `scripts/release/args.sh` (usage, parsing, validation), following the issue's "Parsing rules" and "Implementation notes". Reuse `validate_semver` from `scripts/bump-version/lib.sh` in a subshell. Stay compatible with bash 3.2. A valid request prints `Release steps are not implemented yet.` to stderr and exits `1`.

Relies on: [release-script.md](docs/agents/specs/release-script.md), "CLI reference" and "Failure handling".

### Step 2 — Verify
Run `shellcheck -x scripts/release.sh scripts/release/*.sh`. With `/bin/bash`, run no arguments, `--help` (alone and mixed with bad arguments), each validation error, a repeated flag, and valid requests with and without versions. Check exit codes, streams and that `git status` is unchanged.

## Files to Change
- `scripts/release.sh` — new entrypoint.
- `scripts/release/args.sh` — new: usage, parsing, validation.

## Notes
- No CI job runs `shellcheck` on `scripts/`, and none is added.
