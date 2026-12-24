# Product Owner Plan: Write the scripts/release spec for epic #378

Main plan: [plan.md](plan.md)

## Shared contracts

None — this is a single-owner plan with no other agent involved.

Planned without the declared spec at `docs/agents/specs/release-script.md` by user choice in
discuss-issue — this issue is itself the one that creates that file.

## Implementation Steps

### Step 1 — Create the hub `docs/agents/specs/release-script.md`

Write a single file (no parts folder), in the style of the existing specs
(`docs/agents/specs/python-client.md`, `docs/agents/specs/integrations.md`): a short intro
paragraph, then `## Scope` (in/out, from epic #378's final body), then one `##` section per
part below, then a `## Fold map` and the pointer header.

Header, right after the `# Release Script (spec)` title:

```markdown
**Status:** Drafting
**Folded by:** the sub-issue of #378 that carries the fold type label
Parent epic: #378 ("Add a `scripts/release` script to automate the project release flow")
```

> Promote `Status` to `Ready` in the same PR (this split has no enhancement sub-issues to do
> it later — see issue #379's `## Expected Behavior`). Never write a literal issue number in
> `Folded by`: the fold issue's number isn't known yet.

`## Parts` (section anchors in this one file — list them right under the header so the hub
reads as an index of itself):

- **Context & scope** — the problem (manual release runbook in
  `docs/agents/deployment/operations.md#release` /
  `#release-a-client-package`), what's in/out of scope, alternatives considered and rejected
  (`/ship`/`/steward` — need a Claude session, this must be a plain script; stopping short at
  branch/bump/push and leaving merge+tag manual — defeats the point).
- **CLI reference** — exact usage/help text; every flag and its shape:
  - `--project [X.Y.Z]`, `--cli [X.Y.Z]`, `--nodejs-client [X.Y.Z]` — combinable, each with an
    optional version (default: README's "Next Release" for `project`, next patch for a
    client, same defaulting `scripts/bump-version.sh` already has).
  - `--yes` — skip the merge and tag confirmation prompts.
  - `--dry-run` — bump/branch/commit locally; no push, PR, merge, or tag.
  - `--help`, and no arguments at all (same output as `--help`, exit 0).
  - Validation errors and their exit code/message: bad version string, unknown flag,
    `--dry-run` combined with `--yes` (harmless no-op — decide and state whether it's
    accepted or refused).
- **Release flow** — the exact step sequence:
  1. Preflight: refuse on a dirty working tree (same posture as a normal release).
  2. Detect an existing open release branch/PR (name the detection rule — e.g. a branch
     matching `release/*` with an open PR) and resume it instead of opening a duplicate.
  3. Branch (name the convention), call `scripts/bump-version.sh` once per requested target,
     commit, push.
  4. Open (or reuse) the PR; name its title/body convention.
  5. Poll the PR (name the exact `gh` command/fields used, e.g. `gh pr checks` /
     `gh pr view --json mergeStateStatus,statusCheckRollup`, and the polling interval) until
     green and mergeable, or until it is red/conflicted/blocked — see Failure handling.
  6. Confirm (unless `--yes`) showing what is about to happen, then merge.
- **Tagging** — bare `X.Y.Z` for `project`; `pidgey-client-vX.Y.Z` / `pidgey-cli-vX.Y.Z` for
  the clients (matching `docs/agents/deployment/operations.md#release-a-client-package`'s
  existing tag formats); the combined-release sequencing (library tag first, wait for
  `publish_client` to succeed — name how the script detects that, e.g. polling
  `npm view pidgey-client@X.Y.Z version` or the CircleCI workflow — then the CLI tag);
  confirm (unless `--yes`) before each tag push.
- **Failure handling** — exact exit code/message for: red CI, merge conflicts, a non-mergeable
  PR, a failed/timed-out publish wait. In every case: print the PR URL and the reason, exit
  non-zero, no auto-recovery. State explicitly that re-running the script after fixing the
  cause is safe (idempotent, like `scripts/bump-version.sh`).
- **Testing** — `--dry-run` is checked by inspecting the local diff/branch/commit it produces;
  full end-to-end coverage only comes from using the script for a real release (same as
  `scripts/bump-version.sh` today — there is no dedicated test suite for either).
- **Docs fold-in** — states plainly that this spec folds entirely into the existing
  [Release](../../deployment/operations.md#release) and
  [Release a client package](../../deployment/operations.md#release-a-client-package) runbooks
  (describing `scripts/release` as the primary path, manual steps kept as a documented
  fallback); no new as-built doc file, mirroring `scripts/bump-version.sh`'s own lack of one.

`## Fold map` (end of the file):

```markdown
## Fold map

| Part | Destination |
| --- | --- |
| CLI reference, Release flow, Tagging, Failure handling | docs/agents/deployment/operations.md (Release / Release a client package runbooks) |
| Testing | drop |
```

### Step 2 — Index the hub in `docs/agents/specs.md`

- Add a `Status` column to the **Specs** table header (`| Spec | Status | Purpose |`) — the
  first use of this column in the repo.
- Add the new row: `release-script`, status `Ready`, purpose summarizing the CLI shape and
  linking the epic, e.g. "Flag-based `scripts/release` script automating branch/bump/push, PR
  open/monitor/merge, and tagging (epic #378); not built yet."
- Give the two existing rows (`python-client`, `integrations`) a `—` in the new `Status`
  column — they predate this status model and their state is already described in their own
  `Purpose` text; do not otherwise edit their rows.

## Files to Change

- `docs/agents/specs/release-script.md` — new file, the hub described in Step 1.
- `docs/agents/specs.md` — add the `Status` column and the new row, as in Step 2.

## Notes

- Documentation only: no code, schema, or test change in this issue.
- This is the first spec in the repo to use the `Status`/`Fold map`/`Folded by` convention
  from the current `arcanum-split-issue` templates. `docs/agents/architecture/spec-pipeline.md`
  (referenced by the fold sub-issue's template, #381) and the `spec_fold_check` tooling it
  mentions do not exist yet in this repo — likely added by a newer `arcanum` version this repo
  hasn't picked up via `/arcanum-migrate`. Out of scope for this issue; flagged for whoever
  implements #381 (the fold issue).
- `architect` reviews the finished hub against epic #378's final body before this issue is
  considered done (per the issue's `## Solution`); no separate plan step is needed for a
  review.
