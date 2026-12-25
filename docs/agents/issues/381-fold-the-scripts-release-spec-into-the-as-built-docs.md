# Issue: Fold the scripts/release spec into the as-built docs

**Spec hub:** [docs/agents/specs/release-script.md](docs/agents/specs/release-script.md)

## Description

Epic #378 (*Add a `scripts/release` script to automate the project release flow*) is split via
the spec-driven flow. `scripts/release.sh` and `scripts/release/*.sh` are built (#384, #385,
#386, #387; #388 is also closed). This issue is the fold issue for the spec: it moves the
spec's durable content into the as-built docs under `docs/agents` and removes the spec. The
spec hub is the path in this issue's `**Spec hub:**` pointer.

The `spec_fold_check` preflight passes as of 2026-12-25.

## Solution

### What to do

Follow the fold step order in `docs/agents/architecture/spec-pipeline.md#fold` (arcanum's
pipeline doc):

1. Run the `spec_fold_check` preflight before editing anything. Do not proceed while it refuses.
2. Write the destination of the hub's `## Fold map`, with its provenance footers. Fold the final
   state, in present tense, never pasted verbatim.
3. Make the related doc updates listed under [Related doc updates](#related-doc-updates).
4. Remove `docs/agents/specs/release-script.md` and its row in `docs/agents/specs.md`, last.
5. Run `spec_fold_check --verify`.

Never rewrite historical issues. A re-run with the same map changes nothing and never
duplicates folded content or a footer.

### Scope

- The only Fold map destination is `docs/agents/deployment/operations.md`. **No new as-built doc
  for `scripts/release.sh` is created**, as the hub's `## Docs fold-in` and `## Fold map` say.
- Docs only: no change to `scripts/`, CI or `docs/guides/`.
- The Python client release runbooks are unchanged: the script does not cover that client.

### Layout in `operations.md`

Keep the `## Release` and `## Release a client package` headings unchanged, since other docs
link to their anchors.

- `## Release`: `scripts/release.sh` is the primary path. Subsections cover usage (flags,
  defaults, `--yes`, `--dry-run`), what a run does, resuming, and failures with their exit
  codes. The current manual steps stay as a "by hand" fallback, including the
  `scripts/bump-version.sh` step and release PR that precede the tag. The post-deploy
  verification applies to both paths.
- `## Release a client package`: the script is the primary path, with a link to the shared
  usage in `## Release` instead of a copy. It covers the tag formats and the combined-release
  order (library tag, npm wait, then CLI tag). The manual steps stay as the fallback.
- Each of the two sections ends with
  ``> Folded from spec `docs/agents/specs/release-script.md` by #381.``

### What must be documented

Where the spec and the merged code disagree, the docs follow the code. Besides the spec's
`CLI reference`, `Release flow`, `Tagging` and `Failure handling`, cover these behaviours of the
code that the spec does not state or states only partly:

- `gh` is required (and `npm` when both clients are released).
- Untracked files make the working tree dirty.
- More than one open release PR stops the run.
- A release branch that diverged from its `origin` copy stops the run, and so does a release
  with no commit ahead of `origin/main`.
- The run changes the checkout: it can end on the release branch or detached at `origin/main`,
  including after `--dry-run`.

Keep the safety-relevant behaviour explicit:

- PRs from forks are never resumed, since the repository is public.
- The merge is pinned to the head seen green (`--match-head-commit`).
- `main` has no branch protection, so the script itself waits for the CircleCI `main` check.
- Codacy checks are ignored.
- `--yes` skips every confirmation, both for the merge and for tags that deploy to production or
  publish a package.

### Related doc updates

Outside the Fold map (no footer needed), so that the docs describe the system as built:

- `docs/agents/folder-structure.md`: the `scripts/` row also lists `bump-version.sh` and
  `release.sh`. Check `docs/agents/architecture/repository-layout.md` for the same omission.
- `docs/agents/deployment.md`: the `operations.md` row mentions `scripts/release.sh`.
- `docs/agents/deployment/known-gaps.md`:
  - add that `scripts/release.sh` has no automated tests and has not yet run a real release
    (no `release/*` PR exists), if that is still true when the fold runs;
  - under "Releasing both clients at once", note that `scripts/release.sh` waits for the library
    on npm before pushing the CLI tag, while the gap remains for tags pushed by hand.

### Acceptance criteria

- `spec_fold_check` passes before the edits, and `spec_fold_check --verify` passes on the PR.
- Both destination sections carry their provenance footer.
- No spec file and no `docs/agents/specs.md` row for the hub remain.
- The documented flags, defaults, messages and exit codes match `scripts/release.sh --help` and
  the code. No real release is run to verify them.
- Existing links into `operations.md` still resolve.

### Dependencies

The implementation-split issue (#380) and the implementation issues (#384 to #387) are closed,
so nothing blocks this issue.
