# Issue: Add the release script entrypoint, arguments and help

**Spec hub:** [docs/agents/specs/release-script.md](docs/agents/specs/release-script.md)

## Description

`scripts/release.sh` does not exist yet. This first slice creates it and the `scripts/release/` helper folder, laid out like `scripts/bump-version`.

This issue implements part of the spec for #378. The spec hub is the path in this issue's `**Spec hub:**` pointer. The hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [CLI reference](docs/agents/specs/release-script.md#cli-reference), [Failure handling](docs/agents/specs/release-script.md#failure-handling)

## Problem

Nothing parses a release request yet, so the later slices have no entrypoint to build on.

## Expected Behavior

- `--help` and no arguments print the usage and exit `0`.
- Unknown flag, malformed version and missing target exit `2` with the hub's messages.
- A valid request changes nothing and exits `1`.
- A repeated target flag exits `2`.
- `shellcheck` passes on the new and changed scripts.
- Responsible agent: `infra`. The runbook update is not part of this issue (#381).

## Solution

### What to do

- Add the `scripts/release.sh` entrypoint, which sources one helper file per concern from `scripts/release/*.sh`.
- Parse `--project`, `--cli`, `--nodejs-client` (each with an optional version), `--yes` and `--dry-run`, and keep targets in the order `project`, `nodejs-client`, `cli`.
- Print the usage for `--help` and for no arguments, and implement the validation errors.
- Until the later slices land, a valid request exits non-zero saying the release steps are not implemented, and changes nothing.

- Carry the `**Implements:**` links above to the hub sections this issue implements.

### Parsing rules

The hub is silent on these; they are settled here.

- `--help` anywhere in the arguments prints the usage to stdout and exits `0`, whatever else was given.
- A target flag takes the next argument as its version only if that argument does not start with `-`. An empty or `v`-prefixed value is a malformed version.
- Any other argument, including a stray positional value and the `--cli=1.2.3` form, is an `Unknown flag`.
- Repeating a target flag exits `2` with `<flag> given more than once. See --help.`. Repeating `--yes` or `--dry-run` is harmless.
- Errors go to stderr. The first offending argument is reported; the missing-target check runs after all arguments are read.

### Implementation notes

- Files: `scripts/release.sh` (executable, `set -euo pipefail`) and `scripts/release/args.sh`. Later slices add their own files.
- Version format: reuse `validate_semver` from `scripts/bump-version/lib.sh`, called in a subshell so the script can print the hub's message and exit `2`. `bump-version` itself is not changed.
- Must run on the bash 3.2 that macOS ships: no associative arrays, and no expansion of possibly empty arrays under `set -u`.
- Parsing records, for the later slices, which targets were requested, each explicit version (empty when omitted) and the `--yes` and `--dry-run` flags.
- Default versions are not resolved here: the next slice reads them from `origin/main`.
- A valid request prints `Release steps are not implemented yet.` to stderr and exits `1`.
- Add the repeated-flag row to the hub's "Validation errors" table in the same change.

### Decisions

| Topic | Decision |
| --- | --- |
| Scope | Only parsing, usage and validation. No git, `gh`, npm or file changes by the script. |
| Alternative solutions | Plain `case` loop, not `getopts`, which has no long options or optional values. |
| Backward compatibility | Nothing existing changes. |
| Testing | `shellcheck -x`, plus a manual run of each case in the parsing rules and validation errors. No test suite, as the hub says. |
| Security | Versions are validated before later slices use them in branch and tag names; no `eval`. |
| Performance | Not a concern. |

### Dependencies

None.

## Benefits

Later slices add release steps to a tested command-line contract.
