# Issue: Add release preflight, resume, bump, commit and push

**Spec hub:** [docs/agents/specs/release-script.md](docs/agents/specs/release-script.md)

## Description
With argument parsing in place (#384), `scripts/release.sh` needs to prepare the release branch.

This issue implements part of the spec for #378. The spec hub is the path in this issue's `**Spec hub:**` pointer. The hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [Release flow](docs/agents/specs/release-script.md#release-flow), [Failure handling](docs/agents/specs/release-script.md#failure-handling), [Testing](docs/agents/specs/release-script.md#testing)

## Problem
The script only parses its arguments: a valid request changes nothing and exits `1`. No release branch is prepared.

## Expected Behavior
### Acceptance criteria

- A dirty tree exits `1` and changes nothing.
- `--dry-run` leaves a local branch and commit and has no remote side effect.
- Running it twice creates no second commit.
- An open release PR that does not match exits `1`; a fork's PR is never resumed.
- `shellcheck` passes on the new and changed scripts.
- Responsible agent: `infra`. The runbook update is not part of this issue (#381).

## Solution

### What to do

- Refuse a dirty working tree, then fetch from `origin`.
- Detect an open release PR, only from this repository into `main` with a valid `release/*` head: resume it if it matches the request, otherwise stop and name it.
- Create or reuse the `release/<summary>` branch from `origin/main`, run `scripts/bump-version.sh` per target, commit only if something changed, and push.
- `--dry-run` stops before the push.
- Resume of a **merged** PR with missing tags is not part of this issue: it lands with tagging.

- Carry the `**Implements:**` links above to the hub sections this issue implements.

### Scope boundaries

- In: preflight, open-PR resume detection, branch, bump, commit, push and `--dry-run`, in new files under `scripts/release/`.
- Out: opening, polling and merging the PR (#386), tagging and merged-PR resume (#387), the runbook (#381), and any change to `scripts/bump-version.sh`.
- Until #386 lands, a non-dry run that pushed the branch (or found a matching open PR) reports it, says the remaining steps are not implemented, and exits `1`.

### Decisions

#### Preflight

- Dirty means `git status --porcelain` prints anything, untracked files included (ignored files are not).
- A failed `git fetch`, or a missing, unauthenticated or failing `gh`, exits `1`. A failed PR query is never read as "no open PR".

#### Resume detection

- List open PRs into `main` and drop cross-repository ones (`isCrossRepository`).
- A release head is exactly `release/` followed by `project-X.Y.Z`, `nodejs-client-X.Y.Z` and `cli-X.Y.Z`, each optional, at least one, in that order, joined by `-`. Any other head is ignored.
- A PR matches when its target set equals the requested one and every explicit version is equal. An omitted version matches any.
- More than one open release PR: stop with `1` and name them all, even if one matches.
- With `--dry-run`, a matching open PR is reported and the run exits `0` without changing anything.

#### Branch and versions

- Default versions are read from `origin/main`, not from whatever was checked out: detach at `origin/main`, resolve the defaults with the `bump-version` helpers, then create `release/<summary>`.
- A branch with no open PR (including one whose PR was closed unmerged) is reused: local, or tracking `origin`'s if only that exists, fast-forwarded when behind. A diverged branch exits `1`. No rebase and no force push.

#### Bump, commit, push

- Stage tracked changes only (`git add -u`). The commit message names every target and version, e.g. `Release project 1.4.0, cli 2.1.0`.
- If the branch has no commit ahead of `origin/main` after the bumps, there is nothing to release: exit `1` without pushing. This adds to the hub, which would push an empty branch.
- A failed bump, commit or push exits `1` with no automatic recovery, leaving the tree and branch as they are.
- The run leaves the release branch checked out.

### Edge cases

- The script checks out another commit while it is running, so the body of `scripts/release.sh` must be parsed in full before the first checkout (wrap it in a `main` function).
- The scripts must work with macOS bash 3.2.

### Testing

`shellcheck`, plus manual `--dry-run` runs: a dirty tree, a clean first run, and a second run on the same branch.

### Security

The repository is public: only same-repository PRs are resumed, and versions taken from a branch name are matched against the strict pattern above before use.

### Backward compatibility

None affected: the script's release steps are still a placeholder.

### Dependencies

Blocked by the issue that adds the entrypoint, arguments and help (#384, merged).
