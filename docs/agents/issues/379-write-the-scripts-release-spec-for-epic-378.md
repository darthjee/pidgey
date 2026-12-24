# Issue: Write the scripts/release spec for epic #378

**Spec hub:** [docs/agents/specs/release-script.md](docs/agents/specs/release-script.md)

## Description

Write the forward-looking spec for epic #378 (*Add a `scripts/release` script to automate the
project release flow*) at `docs/agents/specs/release-script.md`, as a single file (no parts
folder — the scope is comparable to one spec file, not the larger `python-client` epic).
Documentation only: no code, schema, or test change.

## Problem

Epic #378 settled the shape of `scripts/release` (flag-based CLI, `scripts/release/*.sh`
subfolder, failure handling, confirmation defaults, edge cases, alternatives considered,
testing approach) through an enhancement dialogue, but the decisions live only in the GitHub
issue body. Issue bodies are not part of the repository docs, are hard to diff, and are not
what agents read when they implement a slice. Per `AGENTS.md`, a forward-looking design that is
agreed but not built belongs in `docs/agents/specs/`, listed in `docs/agents/specs.md`. Without
it, the implementation-split issue (#380) would have to re-derive the contract from a long
epic body, and drift between the eventual implementation issues is likely.

## Expected Behavior

- `docs/agents/specs/release-script.md` exists as a single-file hub: `Status: Drafting`,
  promoted to `Ready` in the same PR (this split has no enhancement sub-issues to promote it
  later), a `## Parts` list of its own section anchors, a `## Fold map`, and `**Folded by:**`
  naming the fold sub-issue of #378 by its label (never a literal issue number — it isn't known
  yet).
- `docs/agents/specs.md`'s **Specs** table gains a `Status` column (the first use of the
  Drafting/Ready/Implementing status model in this repo): this row gets `Ready`; the two
  pre-existing rows (`python-client`, `integrations`) get `—`, since they predate the model and
  their state is already described in their own `Purpose` text — backfilling them is out of
  scope here.
- Where the spec and the as-built docs disagree on **current** behaviour, the as-built docs win
  (same rule as the `python-client` spec).
- No code, migration, test, or fixture change.

## Solution

Create `docs/agents/specs/release-script.md` with these `## Parts` (section anchors within
the one file):

- **Context & scope** — the Context above: the problem, what's in/out of scope, alternatives
  considered and why rejected (`/ship`/`/steward` instead of a plain script; stopping short at
  branch/bump/push and leaving merge+tag manual).
- **CLI reference** — exact usage text for `--help`/no-args, every flag (`--project [X.Y.Z]`,
  `--cli [X.Y.Z]`, `--nodejs-client [X.Y.Z]`, `--yes`, `--dry-run`), which flags combine, and
  the validation errors (bad version, unknown flag, conflicting flags).
- **Release flow** — the exact step sequence: preflight (clean working tree required; detect
  an existing open release branch/PR and resume it instead of duplicating it), branch, call
  `scripts/bump-version.sh` once per requested target, commit, push, open (or reuse) the PR,
  poll it (the `gh` fields/command used, the polling interval, what counts as green/mergeable),
  confirm (unless `--yes`), merge.
- **Tagging** — the bare `X.Y.Z` tag for `project`; `pidgey-client-vX.Y.Z` /
  `pidgey-cli-vX.Y.Z` for the clients; the combined-release sequencing (library tag first, wait
  for `publish_client` to succeed, then the CLI tag); the confirm-before-tag prompt (unless
  `--yes`).
- **Failure handling** — exact exit codes/messages for red CI, conflicts, a non-mergeable PR,
  and a failed/timed-out tag wait; no auto-recovery; safe to re-run after a partial failure.
- **Testing** — how `--dry-run` (bump/branch/commit locally, no push/PR/merge/tag) is
  verified, and that full end-to-end coverage comes only from using it for a real release, the
  same way `scripts/bump-version.sh` is exercised today.
- **Docs fold-in** — this spec folds entirely into the existing
  [Release](../deployment/operations.md#release) and
  [Release a client package](../deployment/operations.md#release-a-client-package) runbooks in
  `docs/agents/deployment/operations.md` (describing `scripts/release` as the primary path,
  manual steps kept as a documented fallback); no new as-built doc file is created, mirroring
  how `scripts/bump-version.sh` itself has no dedicated doc page.

### Fold map (starting point; later issues refine it)

| Part | Destination |
| --- | --- |
| CLI reference, Release flow, Tagging, Failure handling | `docs/agents/deployment/operations.md` (Release / Release a client package runbooks) |
| Testing | `drop` (no standalone as-built doc; covered by the runbook text and the script's own `--help`) |

### Decisions for this spec

| Decision | Choice |
| --- | --- |
| Level of detail | Precise enough — exact flags, step sequence, exit/error behavior, tag names — that the implementation-split issue (#380) can mechanically derive implementation issues from it without re-deriving design decisions. |
| Shape | Single file, no parts folder: this scope is comparable to one spec file, not the larger `python-client` epic. |
| Owner | `product-owner` writes the hub (area docs under `docs/agents/` are its scope, per `AGENTS.md` and the precedent of #312/#313 for the `integrations` spec); `architect` reviews that it matches epic #378's final body. |

## Benefits

- One reviewed, diffable contract for `scripts/release`, read by the agent(s) that implement
  it, instead of a long epic issue body.
- Decisions can be amended by PR before implementation starts, instead of by editing an issue
  body.
- A clear fold-in map makes removing the spec at the end of the epic mechanical.

## Dependencies

None — this is the first issue of the split.
