# infra Plan: Tag the release and wait for the library publish

Main plan: [plan.md](plan.md)

## Shared contracts

The behaviour `infra` implements and `product-owner` records in the hub is the one in the issue's `Resume of a merged release PR`, `Tagging details` and `npm wait` sections. If `infra` has to change any of it while implementing, the hub update follows the script.

Spec: [Release Script (spec)](docs/agents/specs/release-script.md)
Spec revision: `sha256:aa9ecd742aae4adc75a99773b0ad5535465c02d0b761b81f5c5a9e70c1f3ab67`
The spec wins on technical detail; the issue on scope.

## Steps

- [01 — Tag the merge commit](infra/01-tag-the-merge-commit.md)
- [02 — Wait for the library publish](infra/02-wait-for-the-library-publish.md)
- [03 — Resume a merged release PR](infra/03-resume-a-merged-release-pr.md)
- [04 — Exercise the flow with stubs](infra/04-exercise-the-flow-with-stubs.md)

## CI Checks
- No CircleCI job covers `scripts/release*`: run `shellcheck -x scripts/release.sh scripts/release/*.sh` locally.

## Notes
- The script must run on macOS bash 3.2: no associative arrays or `mapfile`, and no `sort -V`.
- Every new file is sourced by `scripts/release.sh` before the first checkout, like the others.
- The runbook (`docs/agents/deployment/`) is not touched (#381).
