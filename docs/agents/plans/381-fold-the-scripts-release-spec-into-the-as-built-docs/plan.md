# Plan: Fold the scripts/release spec into the as-built docs

Issue: [381-fold-the-scripts-release-spec-into-the-as-built-docs.md](../../issues/381-fold-the-scripts-release-spec-into-the-as-built-docs.md)

## Overview
Move the durable content of the release-script spec into the release runbooks in
`docs/agents/deployment/operations.md`, make the small related doc updates, and remove the spec.
Docs only.

## Context
`scripts/release.sh` and `scripts/release/*.sh` are built. This is the fold issue of epic #378.

Spec: [Release Script (spec)](../../specs/release-script.md)
Spec revision: `sha256:6791ec2c80d8eddca2cdcd88d92e8f592617245e0eb58528a3603d9727ab8cba`
The spec wins on technical detail; the issue on scope.

Once the fold removes the spec, the link above goes dead; that is expected. During the fold,
where the spec and the merged code disagree, the docs follow the code (arcanum's fold rule and
the issue).

## Implementation Steps

### Step 1 — Preflight and rewrite the runbooks
Run the preflight first, and stop if it refuses (arcanum's script, from the arcanum install):
`arcanum/_lib/spec_fold_check.sh <repo_path> docs/agents/specs/release-script.md 381`.

In `docs/agents/deployment/operations.md`, keep the `## Release` and
`## Release a client package` headings unchanged. Rewrite in present tense, from the code.

- `## Release`: `scripts/release.sh` first, with subsections for usage (flags, defaults from
  `origin/main`, `--yes`, `--dry-run`, `--help` and no arguments, validation errors), what a run
  does, resuming (open and merged release PRs, superseded targets, the explicit-higher-version
  escape), tags and confirmations, and failures with exit codes `1` to `6`. Then a "by hand"
  fallback: `scripts/bump-version.sh`, release PR, then today's tag steps. The CircleCI watch and
  the verification list apply to both paths.
- Cover the code behaviours listed in the issue's "What must be documented": `gh`/`npm`
  requirements, untracked files, several open release PRs, diverged branch, nothing to release,
  the changed checkout, fork exclusion, `--match-head-commit`, the CircleCI `main` check,
  ignored Codacy checks, and what `--yes` skips.
- `## Release a client package`: the script first, linking to the usage in `## Release`; tag
  formats and order (library tag, npm wait, CLI tag). Keep the existing manual steps as the
  fallback.
- End each of the two sections with
  ``> Folded from spec `docs/agents/specs/release-script.md` by #381.``

Relies on: [CLI reference](../../specs/release-script.md#cli-reference),
[Release flow](../../specs/release-script.md#release-flow),
[Tagging](../../specs/release-script.md#tagging),
[Failure handling](../../specs/release-script.md#failure-handling),
[Fold map](../../specs/release-script.md#fold-map)

### Step 2 — Related updates, remove the spec, verify
- Add `bump-version.sh` and `release.sh` to the `scripts/` row of
  `docs/agents/folder-structure.md` and of `docs/agents/architecture/repository-layout.md`
  (both omit them).
- Mention `scripts/release.sh` in the `operations.md` row of `docs/agents/deployment.md`.
- In `docs/agents/deployment/known-gaps.md`, add the gap "`scripts/release.sh` not tested or
  exercised yet" (re-check that there is still no merged `release/*` PR), and note under
  "Releasing both clients at once" that the script waits for the library on npm before the CLI
  tag, while the gap remains for tags pushed by hand.
- Last, delete `docs/agents/specs/release-script.md` and its row in `docs/agents/specs.md`.
- Run `arcanum/_lib/spec_fold_check.sh <repo_path> --verify docs/agents/specs/release-script.md 381`.
- Check that the documented flags, messages and exit codes match `scripts/release.sh --help` and
  the sources, and that the links into `operations.md` still resolve. Do not run a real release,
  nor `--dry-run` (it creates a branch and a commit).

## Files to Change
- `docs/agents/deployment/operations.md` — the fold destination
- `docs/agents/folder-structure.md`, `docs/agents/architecture/repository-layout.md` — `scripts/` row
- `docs/agents/deployment.md` — index row
- `docs/agents/deployment/known-gaps.md` — new gap and one note
- `docs/agents/specs/release-script.md` — deleted
- `docs/agents/specs.md` — index row removed

## Notes
- No agent split: everything is in `architect`'s docs except the one-row removal in
  `docs/agents/specs.md` (`product-owner`'s), which the fold carries out in the same PR.
