# Issue: Open, poll and merge the release PR

**Spec hub:** [docs/agents/specs/release-script.md](docs/agents/specs/release-script.md)

## Description
The release branch is pushed; the script now takes it to a merged, green commit on `main`.

This issue implements part of the spec for #378. The spec hub is the path in this issue's `**Spec hub:**` pointer. The hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [Release flow](docs/agents/specs/release-script.md#release-flow), [Failure handling](docs/agents/specs/release-script.md#failure-handling)

## Problem
`scripts/release.sh` stops after pushing the release branch (or finding the open release PR) and exits `1`: the PR still has to be opened, watched and merged by hand.

## Expected Behavior
### Acceptance criteria

- A PR with no CircleCI `main` check yet is never merged.
- Red CI, conflicts, other blocks and timeouts exit with the hub's codes and print the PR URL.
- A declined or unreadable confirmation exits `1` without merging.
- A failing or pending Codacy check does not stop or delay the merge; any other failing check does.
- `shellcheck` passes on the new and changed scripts.
- Responsible agent: `infra`. The runbook update is not part of this issue (#381).

## Solution
### What to do

- Open the PR (title `Release <summary>`, body listing targets and versions), or continue with the resumed one.
- Poll it until green as the hub defines it, including the required CircleCI `main` check.
- Confirm unless `--yes`, then squash merge.
- Amend the hub with the Codacy exception below (Release flow steps 5 and 7, Failure handling).
- Wait for CI on the merge commit in `main`.
- Implement exit codes `1`, `3`, `4` and `5` and the 30-minute timeouts.

- Carry the `**Implements:**` links above to the hub sections this issue implements.

### Problems and the Codacy exception

- No problem is ignored: red CI, a conflict, any other block or a timeout stops the script, and the release goes on only after the problem is fixed and the script is re-run. The script itself attempts no fix.
- The only exception is Codacy. Check runs whose name starts with `Codacy` are neither waited for nor counted as failures, on the PR and on the merge commit. A Codacy upload step failing inside a CircleCI job is a CircleCI failure and still blocks.
- A failing or pending Codacy check makes `mergeStateStatus` `UNSTABLE` (`main` has no branch protection). `UNSTABLE` is therefore accepted when every other check has passed; otherwise only `CLEAN` is green. This changes the hub, which is amended in this issue's PR.

### What green means

- The check run named `main` (CircleCI) is present and successful, and every other non-Codacy check run and status context has finished.
- Passing: `SUCCESS`, `NEUTRAL`, `SKIPPED`. Any other finished conclusion, and the status states `FAILURE` and `ERROR`, are red (exit `3`).
- On the merge commit, read both its check runs and its commit statuses (`gh api`), and apply the same rule.

### Edge cases

- Poll the PR by its number or URL, not by branch name, so a fork's branch of the same name is never picked.
- Merge with `--match-head-commit` set to the head that was seen green, so a later push is never merged unchecked. A refused or failed merge exits `5`.
- A red check exits `3` as soon as it is seen, without waiting for the rest.
- Once every non-Codacy check has finished, a `mergeStateStatus` that is not green, `UNKNOWN` or `DIRTY` (e.g. `BLOCKED`, `BEHIND`, `DRAFT`) exits `5` without waiting for the timeout.
- A PR merged by someone else while polling moves on to waiting for `main`. A PR closed unmerged exits `5`.
- A failed `gh` query while polling is retried until the 30-minute timeout; it is never read as green.
- Only `y` or `yes` confirms. No input to read from, without `--yes`, exits `1`.
- The release branch is not deleted after the merge.

### Scope boundaries

- In: opening or continuing the PR, polling, confirmation, squash merge and the wait for `main`.
- Out: tagging and the resume of a merged PR with missing tags (#387), the runbook (#381), and any automatic fix.
- Until #387 lands, a run whose merge commit is green reports it, says tagging is not implemented, and exits `1`.

### Testing

`shellcheck`, `--dry-run`, and exercising the check classification with sample `gh` JSON. The full flow is only proven by a real release.

### Dependencies

Blocked by the issue that adds preflight, resume, bump, commit and push (#385, merged).
