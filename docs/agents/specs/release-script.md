# Release Script (spec)

- **Status:** Implementing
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

This spec defines `scripts/release.sh`, a plain shell script (no AI/Claude session involved) that
automates that whole sequence, the same way `scripts/bump-version.sh` already automates the
version-bump step alone.

In scope:

- a `scripts/release.sh` entrypoint and a `scripts/release/*.sh` subfolder it sources from
  (the same layout as `bump-version`), one file per concern
  (argument parsing/help, branch + commit + push, PR open/monitor/merge, tagging per target);
- flag-based target selection (`--project`, `--cli`, `--nodejs-client`), each combinable with
  the others, each taking an optional explicit version;
- `--yes` (skip confirmation prompts) and `--dry-run` (stop after the local commit);
- resuming an existing open release branch/PR instead of duplicating it;
- the combined-release tag sequencing (library tag, wait for `publish_client`, then CLI tag);
- folding this behaviour into the existing Release / Release a client package runbooks once
  built.

Out of scope:

- changing `scripts/bump-version.sh` itself;
- releasing the Python client, which `bump-version.sh` does not cover;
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
scripts/release.sh [--project [X.Y.Z]] [--cli [X.Y.Z]] [--nodejs-client [X.Y.Z]] [--yes] [--dry-run]
scripts/release.sh --help
scripts/release.sh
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
| Repeated target flag | `2` | `<flag> given more than once. See --help.` |
| Malformed version (fails the same validation `bump-version.sh` applies) | `2` | `Invalid version for --<target>: <value>` |
| No target flag given, but at least one other argument given | `2` | `At least one of --project, --cli, --nodejs-client is required. See --help.` |

## Release flow

Targets are always processed and named in the order `project`, `nodejs-client`, `cli`.

1. **Preflight.** Refuse to start on a dirty working tree (same posture as a normal release:
   never bump on top of uncommitted changes). When both client targets are requested, require
   `npm` (see [Tagging](#tagging)) before anything is changed. Then fetch from `origin`.
2. **Resume detection.** Only a PR from this repository (never a fork) into `main`, whose head is
   `release/<summary>` with versions that are valid semver, is ever resumed. The repository is
   public, so without this limit `--yes` could merge a stranger's `release/*` PR.
   - **Merged release PR whose tags are not all on `origin`** (checked first, before the open
     one): resume at step 7, with targets and versions taken from the branch name. Without this,
     re-running after a failure past the merge would bump to a new version.
     - A target of such a PR is **pending** when its tag is not on `origin` and `origin` has no
       tag of that target with an equal or higher version. An older, abandoned release therefore
       never blocks, and an old commit is never tagged (and deployed) after a newer release.
     - When two merged PRs have the same target pending, only the higher version counts; on equal
       versions the last merged PR wins. A target is dropped from an older PR when a newer one
       holds it as pending.
     - The request must match the pending PR by the same rule as for an open one (same targets;
       an omitted version matches any). This prevents, for example, a `--cli` run from pushing a
       pending project tag and deploying to production. The match covers every target of the
       branch name, so a PR with only its `cli` tag left still requires `--cli` in the request.
     - With several pending PRs, the matching one is resumed. With no match, stop (exit `1`) and
       name each pending PR, its missing tags and the flags that finish it. With more than one
       match (e.g. versions omitted), stop (exit `1`) and ask for explicit versions.
     - Escape from a merge commit that will never be green: when the request names, for every
       pending target of a PR, an explicit higher version, that PR is ignored and a new release
       starts. Only such PRs are ignored: any other pending PR the request does not match still
       stops the run.
     - `--dry-run` reports the matching pending PR and exits `0` without tagging.
     - A resumed run goes through the wait for `main` (step 7) like any other. Tags already
       present are skipped.
   - **Open release PR:** resume it only if the requested targets, and any explicit versions,
     match it, and skip to step 5. Otherwise stop and name the open PR.
3. **Branch, bump, commit, push.** Create a release branch from `origin/main`, named
   `release/<summary>` (e.g. `release/project-1.4.0` for a single target,
   `release/project-1.4.0-cli-2.1.0` for a combined release). A branch of that name with no PR
   (left by `--dry-run` or a failed PR creation) is reused: check it out and re-run the bumps.
   Call `scripts/bump-version.sh` once per requested target. Commit the combined bump with a
   message describing every target and version, only if something changed. Push the branch.
   `--dry-run` stops before the push.
4. **Open the PR.** Open a PR from the release branch to `main`, titled `Release <summary>`
   (the same `<summary>` used for the branch), with a body listing each target and version
   being released.
5. **Poll the PR.** Poll
   `gh pr view <branch> --json mergeable,mergeStateStatus,statusCheckRollup` every 30 seconds,
   for up to 30 minutes. `main` has no branch protection, so a new PR can look `CLEAN` before CI
   starts. The PR is green only when the CircleCI `main` check is present and successful, every
   other entry of `statusCheckRollup` (check runs and status contexts) has finished and passed,
   and `mergeStateStatus` is `CLEAN` or, under the Codacy exception, `UNSTABLE`. A `mergeable` of
   `UNKNOWN` keeps polling. See [Failure handling](#failure-handling) for the ways polling stops.
   - **Passing:** the conclusions `SUCCESS`, `NEUTRAL` and `SKIPPED`, and the status state
     `SUCCESS`. Any other finished conclusion, and the status states `FAILURE` and `ERROR`, are
     red.
   - **Codacy exception:** check runs whose name starts with `Codacy` are neither waited for nor
     counted as failures. Because a failing or pending Codacy check makes `mergeStateStatus`
     `UNSTABLE`, `UNSTABLE` is accepted when every other check has passed. A Codacy upload step
     failing inside a CircleCI job is a CircleCI failure and still blocks.
6. **Confirm and merge.** Unless `--yes`, show what is about to happen (targets, versions, PR
   URL) and prompt for confirmation; only `y` or `yes` confirms. Merge with
   `gh pr merge --squash` (the repository allows only squash) and `--match-head-commit` set to the
   head that was seen green, so a later push is never merged unchecked.
7. **Wait for `main`.** The commit to tag is the PR's `mergeCommit`. Wait, for up to 30 minutes,
   for CI on that commit in `main` to be green, as the release runbook requires. Green follows
   the same rule as step 5 (the `main` check, passing results and the Codacy exception), applied
   to both the commit's check runs and its commit statuses.

## Tagging

Once `main` is green, tag the merge commit once per requested target:

- `project` — the bare `X.Y.Z` tag.
- `cli` — `pidgey-cli-vX.Y.Z`.
- `nodejs-client` — `pidgey-client-vX.Y.Z`.

These match the tag formats already documented in
[deployment/operations.md#release-a-client-package](../deployment/operations.md#release-a-client-package).

For a combined client release (`cli` and `nodejs-client` together), tag `nodejs-client` first,
then wait for its `publish_client` CircleCI job to succeed before pushing the `cli` tag: poll
`npm view pidgey-client@X.Y.Z version` every 30 seconds until it resolves, for up to 30 minutes
(no CircleCI token is needed). This is the documented client release order. A `project`
tag has no ordering constraint with the client tags; tags are pushed in the order `project`,
`nodejs-client`, then (after the wait) `cli`, so the wait never delays the deploy.

A tag that already exists on `origin` on the expected commit is skipped. One on another commit
stops the script.

Unless `--yes`, confirm before pushing each tag (name, target commit). The `cli` confirmation is
asked after the wait. A declined or unreadable confirmation exits `1` and pushes no further tag.

Tags and pushes:

- Tags are lightweight, like every existing tag, and created with `--no-sign`.
- Fetch from `origin` after the merge, so the merge commit exists locally (the preflight fetch
  predates it).
- Remote tags are read with `git ls-remote --tags origin`, comparing the peeled commit for
  annotated tags.
- All the run's tags are checked for a conflict (on `origin` or locally, on another commit: exit
  `1`) before any is pushed.
- A local tag on the expected commit that is not on `origin` is just pushed.
- One tag is pushed at a time, by its full ref (`git push origin refs/tags/<tag>`) with
  `--no-follow-tags`, never `--tags`.
- A failed tag push exits `1` with the tag name; re-running resumes.

The npm wait:

- It applies only to a combined client release, and only while the `cli` tag is still to be
  pushed; it also applies when the library tag was skipped because it already existed.
- The version counts as published only when the output of
  `npm view pidgey-client@X.Y.Z version` equals `X.Y.Z`: a missing version fails with `E404` on
  current npm, and prints nothing with exit `0` on some older ones.
- The query passes `--prefer-online --registry https://registry.npmjs.org/`, so a cache or a
  user-configured registry cannot mislead the wait.
- When both client targets are requested, the preflight requires `npm`.
- Known edge: the wait is on the library version of the release even when that library tag was
  superseded. If that version never reached npm, the wait times out (exit `6`) with nothing
  wrong pushed; the way out is an explicit higher version.

## Failure handling

In every failure case: print the PR URL (when there is a PR) and the reason, exit non-zero,
attempt no automatic recovery. Argument errors exit `2` (see
[Validation errors](#validation-errors)).

| Failure | Exit code | Behaviour |
| --- | --- | --- |
| A declined confirmation, or no input to read one from without `--yes` | `1` | Stop and change nothing further. |
| A dirty working tree, an open release PR that does not match the request, pending merged release PRs of which none or more than one matches it, an existing tag on another commit, or a failed tag push | `1` | Stop and print what is in the way. |
| Red CI (a failing non-Codacy entry in `statusCheckRollup`, or a red non-Codacy run or status on the merge commit in `main`) | `3` | Stop polling as soon as it is seen, print the failing check name(s). |
| Merge conflict (`mergeable: CONFLICTING` or `mergeStateStatus: DIRTY`) | `4` | Stop polling, print that the branch needs rebasing. |
| Non-mergeable for another reason, or PR or `main` polling timed out | `5` | Stop polling, print `mergeStateStatus` or what was still pending. |
| A final non-green `mergeStateStatus`: every non-Codacy check has finished and it is not green, `UNKNOWN` or `DIRTY` (e.g. `BLOCKED`, `BEHIND`, `DRAFT`) | `5` | Stop without waiting for the timeout, print `mergeStateStatus`. |
| The PR is closed unmerged | `5` | Stop polling and say so. |
| The merge is refused or fails | `5` | Stop and print the reason. |
| Publish wait failed or timed out (tagging step) | `6` | Print the tag that was pushed, the one withheld, and the npm check that did not resolve in time. |

While polling, a PR merged by someone else is not a failure: the script moves on to step 7. A
failed `gh` query is retried until the 30-minute timeout and is never read as green.

Re-running `scripts/release.sh` after fixing the underlying cause is safe: resume detection
(step 2) picks up the open PR, or the merged PR with missing tags, instead of starting over.

## Testing

`--dry-run` is the test harness: it exercises preflight, resume detection, the bump, the branch
creation and the commit, leaving a local diff/branch/commit that can be inspected directly,
without any network side effect (no push, PR, merge or tag). Full end-to-end coverage — the PR
open/poll/merge flow and tagging — can only come from using `scripts/release.sh` for a real
release, the same way `scripts/bump-version.sh` has no dedicated test suite today and is
exercised by actual use. The new scripts also pass `shellcheck`.

## Docs fold-in

This spec folds entirely into the existing
[Release](../deployment/operations.md#release) and
[Release a client package](../deployment/operations.md#release-a-client-package) runbooks in
`docs/agents/deployment/operations.md`, describing `scripts/release.sh` as the primary path and
keeping the manual steps documented as a fallback. No new as-built doc file is created,
mirroring how `scripts/bump-version.sh` itself has no dedicated doc page.

## Fold map

| Part | Destination |
| --- | --- |
| hub: CLI reference, Release flow, Tagging, Failure handling | `docs/agents/deployment/operations.md` (Release / Release a client package runbooks) |
| hub: Testing | `drop` (covered by the runbook text and the script's own `--help`) |
| hub: Context & scope, Docs fold-in | `drop` (pipeline background and fold instructions, not durable as-built material) |
