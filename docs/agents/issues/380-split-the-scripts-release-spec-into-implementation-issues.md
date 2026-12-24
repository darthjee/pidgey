# Issue: Split the scripts/release spec into implementation issues

**Spec hub:** [docs/agents/specs/release-script.md](docs/agents/specs/release-script.md)

## Description

Epic #378 (*Add a `scripts/release` script to automate the project release flow*) is split via
the spec-driven flow: the generation sub-issue above writes the spec at this issue's pointer;
this issue turns the finished spec into the implementation issues that build `scripts/release`.

This is the implementation split for #378. The spec was written by the earlier sub-issues of
the split. The spec hub is the path in this issue's `**Spec hub:**` pointer.

## Problem

The hub is `Ready` but has gaps that the implementation issues would inherit: the entrypoint and helper folder names collide, re-running after a merge would release a new version, and a new PR can look mergeable before CI starts.

## Expected Behavior

- The hub includes the spec corrections.
- This issue has been split into implementation sub-issues that carry the same pointer.
- The hub's `Status` is `Implementing`.

## Solution

### What to do

The order matters: the spec-driven split only accepts a `Ready` hub, so the hub's `Status`
changes last.

1. Amend the hub with the [spec corrections](#spec-corrections) below, keeping `Status: Ready`,
   and merge that change. It must not close this issue.
2. Run `/arcanum-split-issue` on this issue. That is the spec-driven split: it breaks the work
   into implementation issues that implement the spec's sections.
3. Set the hub's `Status` to `Implementing`, in the hub and in `docs/agents/specs.md`.

### Scope

- **In:** the spec corrections, the implementation split and the `Status` change.
- **Out:** writing `scripts/release` itself; changing `scripts/bump-version.sh`; releasing the
  Python client (`bump-version.sh` does not cover it); any new CI job.

### Spec corrections

Gaps found in the `Ready` hub. The implementation issues are derived from the corrected text.

#### Layout

- The entrypoint is `scripts/release.sh`, with helpers in `scripts/release/*.sh`, like
  `bump-version`. A `scripts/release` file and a `scripts/release/` folder cannot both exist.

#### Preflight, branch and resume

- Refuse a dirty working tree, then fetch and create the release branch from `origin/main`.
- Targets are always processed and named in the order `project`, `nodejs-client`, `cli`.
- A release branch with no PR (left by `--dry-run` or a failed PR creation) is reused: check it
  out, re-run the bumps, commit only if something changed, then push and open the PR.
- An open release PR is resumed only if the requested targets and explicit versions match it.
  Otherwise stop and name the open PR.
- A **merged** release PR whose tags are not all on `origin` is resumed at the tagging step,
  with targets and versions taken from the branch name. Without this, re-running after a
  failure past the merge would bump to a new version, so "re-running is safe" would be false.
- Only PRs from this repository (not forks) into `main`, with a `release/*` head whose parsed
  versions are valid semver, are ever resumed.
- A tag that already exists on the expected commit is skipped. One on another commit stops the
  script.

#### Polling and merging

- `main` has no branch protection, so a new PR can look `CLEAN` before CI starts. Green means:
  the CircleCI `main` check is present and successful, and every other entry of
  `statusCheckRollup` (check runs and status contexts) has finished without failing.
- Also request `mergeable`. A conflict is `mergeable: CONFLICTING` or
  `mergeStateStatus: DIRTY` (`mergeStateStatus` has no `CONFLICTING` value). `UNKNOWN` keeps
  polling.
- Merge with `gh pr merge --squash` (the repository allows only squash). The commit to tag is the
  PR's `mergeCommit`.
- Before tagging, wait for CI on that commit in `main` to be green, as the release runbook
  requires. A red run exits `3`.

#### Waits and exit codes

- PR and `main` CI polling time out after 30 minutes, with exit `5`.
- The publish wait polls `npm view pidgey-client@X.Y.Z version` every 30 seconds, for up to
  30 minutes, then exits `6`. It needs no CircleCI token.
- A declined confirmation, or no input to read one from without `--yes`, exits `1` and changes
  nothing further.

### Decisions

| Topic | Decision |
| --- | --- |
| Alternative solutions | The epic's choice of a plain shell script stands. |
| Backward compatibility | None affected: only a new script and runbook text. |
| Testing | `--dry-run` as in the spec, plus `shellcheck` on the new scripts. No shell test suite, matching `bump-version.sh`. |
| Security | Resume only same-repository PRs (see above): the repository is public, and `--yes` would otherwise merge a fork's `release/*` PR. |
| Performance | Not a concern beyond the polling intervals above. |
| Sub-issue breakdown | Decided in the split dialogue. A natural order is: arguments and help; branch, bump and resume; PR polling and merge; tagging. The runbook update belongs to #381. |

### Dependencies

The generation sub-issue (#379) is done and the hub is `Ready`. The fold sub-issue (#381)
depends on the implementation issues this split produces.

## Benefits

The implementation issues are derived from a corrected contract, so they need no design decisions of their own.
