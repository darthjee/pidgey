# Infra Plan: Make scripts/release.sh create the GitHub release of each tag

Main plan: [plan.md](plan.md)

## Overview

`scripts/release.sh` pushes one tag per target (`0.9.0`, `pidgey-client-v<version>`, `pidgey-cli-v<version>`) and stops there. This plan makes the script create the GitHub release of each tag it pushes, after the tag is on origin, with GitHub's generated notes and the tag name as the title. The creation lives in its own helper, called from the tag step of the script for every target of the run, so a resumed run also creates a missing release. A release that already exists is left as it is.

The release is created with `gh release create <tag> --verify-tag --generate-notes --title <tag>`. The script already requires `gh` in preflight, so no new dependency is added. CircleCI is not changed.

## Context

The script is split by concern under `scripts/release/*.sh`, sourced by `scripts/release.sh`. The tag step is `tag_release` in `scripts/release/tags.sh`: it fetches origin, reads the remote tags, checks for conflicts, then for each target in `TARGETS` calls `push_tag`, which returns early with `The tag <tag> is already on origin.` when origin already has the tag. A release step placed inside `push_tag` would therefore be skipped on a resumed run where the tag is already on origin but the release is missing, so the release call belongs in `tag_release`, after `push_tag`, for every target.

The release helper follows the conventions of the existing helpers: a header comment saying it is meant to be SOURCED and what globals and functions it uses, and failures reported with `stop <code> <message>` from `scripts/release/checks.sh`.

## Implementation Steps

### Step 1 — Add the release helper

Create `scripts/release/github_release.sh`, meant to be SOURCED, with a header comment in the style of `tags.sh` (it uses `ROOT`, `DRY_RUN` is not used here, and `stop` from `checks.sh`).

It defines `create_github_release <tag>`:

- Checks whether the release already exists with `gh release view "$tag"` run from `ROOT` (`git -C "$ROOT"` or a `( cd "$ROOT" && ... )` subshell, as `merged_prs` does). When it exists, prints a line saying the release of `<tag>` already exists and is left as it is, and returns `0`.
- Otherwise runs `gh release create "$tag" --verify-tag --generate-notes --title "$tag"` from `ROOT`. `--verify-tag` makes it fail when the tag is missing on origin instead of creating the tag itself. On success, prints `Created the GitHub release <tag>.`.
- On failure calls `stop 1 "Could not create the GitHub release $tag. Its tag is on origin: run scripts/release.sh again to create it."` (the wording names the missing release and states that a later run creates it, as the issue requires).

Keep the function self-contained: no change of the tag, title or notes per target. The same format serves the project tag and the client tags; only the tag argument differs.

Add a `# shellcheck source-path=SCRIPTDIR source=release/github_release.sh` directive and a `source` line in `scripts/release.sh` right after the `tags.sh` source line, so the helper is parsed before the body runs (the body is parsed in full before the first checkout, as the header of `release.sh` requires). Update the header comment of `scripts/release.sh` only if it needs the new step mentioned (its description of the tag step is "tags that commit once per target"; add that the GitHub release of each tag is then created).

#### Files to Change
- `scripts/release/github_release.sh` — new file: `create_github_release <tag>`, idempotent via `gh release view`, `gh release create --verify-tag --generate-notes --title <tag>`, `stop` on failure.
- `scripts/release.sh` — source `release/github_release.sh` after `release/tags.sh`; mention the release step in the header comment.

### Step 2 — Call the helper for every target in the tag step

In `tag_release` (`scripts/release/tags.sh`), inside the `for target in $TARGETS` loop, call `create_github_release "$tag"` after `push_tag "$tag"`, for every target, so a run where the tag is already on origin still creates a missing release. Compute the tag once in a local variable, as the loop does now, and pass it to both calls. Keep `wait_before_cli_tag` before the CLI tag as it is.

Update `report_tags` so the final listing still names the tags, and add nothing that changes the existing `Released. These tags are on origin, on <commit>:` output beyond the per-target release lines printed by the helper. `push_tag` and `confirm_tag` are not changed: the confirmations still apply to tag pushes only.

Behaviour to preserve: a run with an existing release prints a skip line and succeeds; a run with no release creates it after the tag push; no other output or exit code changes.

#### Files to Change
- `scripts/release/tags.sh` — `tag_release` calls `create_github_release "$tag"` after `push_tag "$tag"` for each target; header comment of the file lists `create_github_release` as used from `github_release.sh`.

## CI Checks

Not applicable: no CI job runs shellcheck or any release script today (`.circleci/` has no shellcheck step). Verification is local, as described in Notes.

## Notes

- Verification, as the issue asks: run `shellcheck scripts/release.sh scripts/release/*.sh` (the `# shellcheck` directives in `scripts/release/*.sh` already expect it); the release scripts have no automated tests, so none are added.
- Rollout, as decided: test first on the Node.js client release (`scripts/release.sh --nodejs-client`), then on the CLI release (`scripts/release.sh --cli`). Check each new tag has a release with generated notes and the tag as its title. Then run a resumed run after deleting one release to confirm the missing release is created and an existing one is skipped.
- Out of scope: backfilling `0.8.0`, `pidgey-client-v0.1.0`, `pidgey-cli-v0.1.0`; CircleCI pipelines are not changed.
- Docs: the as-built docs that describe `scripts/release.sh` (`docs/agents/deployment/operations.md`, `docs/agents/deployment/known-gaps.md`, `docs/agents/architecture/repository-layout.md`) are owned by `architect` and are updated in the same change set if they describe the release outputs. `docs/agents/deployment.md` and `docs/agents/folder-structure.md` are checked for the new helper file.
- The project release `0.9.0` was created by hand before this change and is not recreated by the script (the script skips an existing release).
