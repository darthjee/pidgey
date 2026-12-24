# Release Script (spec)

- **Status:** Ready
- **Origin:** #379
- **Folded by:** #381

Parent epic: #378 ("Add a `scripts/release` script to automate the project release flow").

Single-file hub, no parts folder: `Context & scope`, `CLI reference`, `Release flow`,
`Tagging`, `Failure handling`, `Testing` and `Docs fold-in` below are this hub's own `##`
sections, not a `## Parts` list — the resolver treats a single-file hub that lists any part as
invalid (`docs/agents/architecture/spec-pipeline.md#resolver`), so a single-file hub carries no
`## Parts` heading at all.

## Context & scope

Today, releasing Pidgey (the project itself, or a client package) follows the manual runbook
in [deployment/operations.md#release](../deployment/operations.md#release) and
[deployment/operations.md#release-a-client-package](../deployment/operations.md#release-a-client-package):
create a branch, run `scripts/bump-version.sh`, commit, push, open a PR, watch CI, merge, then
push a tag. Each step is simple; the sequence is tedious and error-prone to do by hand,
especially the client sequencing (library tag first, wait for `publish_client` to succeed, then
the CLI tag). Where this spec and those as-built runbooks disagree on **current** behaviour, the
as-built docs win, the same rule the [python-client](python-client.md) spec uses.

This spec defines `scripts/release`, a plain shell script (no AI/Claude session involved) that
automates that whole sequence, the same way `scripts/bump-version.sh` already automates the
version-bump step alone.

In scope:

- a `scripts/release` entrypoint and a `scripts/release/*.sh` subfolder it sources from, one
  file per concern (argument parsing/help, branch + commit + push, PR open/monitor/merge,
  tagging per target);
- flag-based target selection (`--project`, `--cli`, `--nodejs-client`), each combinable with
  the others, each taking an optional explicit version;
- `--yes` (skip confirmation prompts) and `--dry-run` (stop after the local commit);
- resuming an existing open release branch/PR instead of duplicating it;
- the combined-release tag sequencing (library tag, wait for `publish_client`, then CLI tag);
- folding this behaviour into the existing Release / Release a client package runbooks once
  built.

Out of scope:

- changing `scripts/bump-version.sh` itself;
- any new CI job or pipeline step;
- recovering automatically from CI failures, merge conflicts or a blocked merge — see
  [Failure handling](#failure-handling);
- per-user or non-interactive auth beyond what `gh`/git already provide in the environment the
  script runs in.

### Alternatives considered

- **`/ship` or `/steward` instead of a plain script:** rejected as the primary mechanism —
  those are Claude Code skills that need a Claude session, while `release` must be runnable
  from any terminal or CI with no AI involved, matching `bump-version.sh`.
- **Scripting only branch/bump/push and leaving merge + tag manual:** rejected — monitoring
  and merging the PR, then tagging with the client wait-for-publish sequencing, is exactly the
  tedious, error-prone part worth automating; stopping short of it leaves most of the value on
  the table.

## CLI reference

```
scripts/release [--project [X.Y.Z]] [--cli [X.Y.Z]] [--nodejs-client [X.Y.Z]] [--yes] [--dry-run]
scripts/release --help
scripts/release
```

- `--project [X.Y.Z]` — release the project itself. With no version, defaults to the README's
  "Next Release" version, the same default `scripts/bump-version.sh` already uses for `project`.
- `--cli [X.Y.Z]` — release the `pidgey-cli` npm package. With no version, defaults to its next
  patch version, the same default `scripts/bump-version.sh` already uses for `cli`.
- `--nodejs-client [X.Y.Z]` — release the `pidgey-client` npm package. With no version, defaults
  to its next patch version, the same default `scripts/bump-version.sh` already uses for
  `nodejs-client`.
- At least one of `--project`, `--cli`, `--nodejs-client` is required when any argument is
  given at all; they are freely combinable (a combined release bumps every requested target in
  the same branch/PR).
- `--yes` — skip the merge confirmation and the per-tag confirmation prompts; for scripted/CI
  use.
- `--dry-run` — run the bump, branch creation and commit locally, inspectable in the working
  tree, then stop: no push, no PR, no merge, no tag. Combinable with `--yes` as a harmless
  no-op (there is nothing left to confirm once nothing is pushed); the combination is accepted,
  not refused.
- `--help` — prints this usage text and exits `0`.
- No arguments at all — prints the same usage text as `--help` and exits `0`; it never defaults
  to a project release.

### Validation errors

| Condition | Exit code | Message |
| --- | --- | --- |
| Unknown flag | `2` | `Unknown flag: <flag>. See --help.` |
| Malformed version (fails the same validation `bump-version.sh` applies) | `2` | `Invalid version for --<target>: <value>` |
| No target flag given, but at least one other argument given | `2` | `At least one of --project, --cli, --nodejs-client is required. See --help.` |

## Release flow

1. **Preflight.** Refuse to start on a dirty working tree (same posture as a normal release:
   never bump on top of uncommitted changes).
2. **Resume detection.** Look for an existing open release branch (matching the branch naming
   convention below) with an open PR. If found, resume monitoring/merging that PR instead of
   opening a duplicate — skip to step 5.
3. **Branch, bump, commit, push.** Create a release branch named `release/<summary>` (e.g.
   `release/project-1.4.0` for a single target, `release/project-1.4.0-cli-2.1.0` for a
   combined release). Call `scripts/bump-version.sh` once per requested target. Commit the
   combined bump with a message describing every target and version. Push the branch.
   `--dry-run` stops here.
4. **Open the PR.** Open a PR from the release branch to `main`, titled `Release <summary>`
   (the same `<summary>` used for the branch), with a body listing each target and version
   being released.
5. **Poll the PR.** Poll `gh pr view <branch> --json mergeStateStatus,statusCheckRollup` at a
   30-second interval until `statusCheckRollup` is all green and `mergeStateStatus` is
   `CLEAN`, or until a check fails, the PR becomes `CONFLICTING`, or `mergeStateStatus` reports
   a block — see [Failure handling](#failure-handling).
6. **Confirm and merge.** Unless `--yes`, show what is about to happen (targets, versions, PR
   URL) and prompt for confirmation before merging. Merge the PR once confirmed.

## Tagging

After the PR merges, tag the merge commit once per requested target:

- `project` — the bare `X.Y.Z` tag.
- `cli` — `pidgey-cli-vX.Y.Z`.
- `nodejs-client` — `pidgey-client-vX.Y.Z`.

These match the tag formats already documented in
[deployment/operations.md#release-a-client-package](../deployment/operations.md#release-a-client-package).

For a combined client release (`cli` and `nodejs-client` together), tag `nodejs-client` first,
then wait for its `publish_client` CircleCI workflow to succeed (poll
`npm view pidgey-client@X.Y.Z version` until it resolves, or poll the CircleCI workflow status
for that tag) before pushing the `cli` tag — the documented client release order. A `project`
tag has no ordering constraint with the client tags and can be pushed at any point in this
step.

Unless `--yes`, confirm before pushing each tag (name, target commit).

## Failure handling

In every failure case: print the PR URL and the reason, exit non-zero, attempt no automatic
recovery.

| Failure | Exit code | Behaviour |
| --- | --- | --- |
| Red CI (a failing check in `statusCheckRollup`) | `3` | Stop polling, print the failing check name(s) and the PR URL. |
| Merge conflict (`mergeStateStatus: CONFLICTING`) | `4` | Stop polling, print the PR URL and that the branch needs rebasing. |
| Non-mergeable for another reason (e.g. blocked by branch protection) | `5` | Stop polling, print `mergeStateStatus` and the PR URL. |
| Publish wait failed or timed out (tagging step) | `6` | Print the tag that was pushed, the one withheld, and the npm/CircleCI check that did not resolve in time. |

Re-running `scripts/release` after fixing the underlying cause is always safe: step 2's resume
detection picks the existing release branch/PR back up instead of starting over, the same
idempotent-rerun posture as `scripts/bump-version.sh` and the rest of the release runbook.

## Testing

`--dry-run` is the test harness: it exercises preflight, resume detection, the bump, the branch
creation and the commit, leaving a local diff/branch/commit that can be inspected directly,
without any network side effect (no push, PR, merge or tag). Full end-to-end coverage — the PR
open/poll/merge flow and tagging — can only come from using `scripts/release` for a real
release, the same way `scripts/bump-version.sh` has no dedicated test suite today and is
exercised by actual use.

## Docs fold-in

This spec folds entirely into the existing
[Release](../deployment/operations.md#release) and
[Release a client package](../deployment/operations.md#release-a-client-package) runbooks in
`docs/agents/deployment/operations.md`, describing `scripts/release` as the primary path and
keeping the manual steps documented as a fallback. No new as-built doc file is created,
mirroring how `scripts/bump-version.sh` itself has no dedicated doc page.

## Fold map

| Part | Destination |
| --- | --- |
| hub: CLI reference, Release flow, Tagging, Failure handling | `docs/agents/deployment/operations.md` (Release / Release a client package runbooks) |
| hub: Testing | `drop` (covered by the runbook text and the script's own `--help`) |
| hub: Context & scope, Docs fold-in | `drop` (pipeline background and fold instructions, not durable as-built material) |
