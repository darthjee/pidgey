# Issue: Make scripts/release.sh create the GitHub release of each tag

## Description

`scripts/release.sh` pushes the release tags (for example `0.9.0`, `pidgey-cli-v0.2.0`) but does not create the matching GitHub release. Make the script create the GitHub release for each tag it pushes, after the tag is on origin, using the same title and notes convention as the existing releases.

## Problem

Releases made by `scripts/release.sh` have tags only. The `0.8.0` release has no GitHub release, and `pidgey-client-v0.1.0` and `pidgey-cli-v0.1.0` have none either. Each release has to be created by hand, and the notes are missed when that is forgotten.

## Expected Behavior

- Every tag that `scripts/release.sh` pushes has a GitHub release of the same name, created by the script.
- The release title is the tag name (`0.9.0`, `pidgey-client-v0.2.0`, `pidgey-cli-v0.2.0`).
- The release notes are GitHub's generated notes: a `## What's Changed` list of merged pull requests and a `Full Changelog` compare link.
- A release that already exists for a tag is left as it is.

## Solution

### Scope

In scope:
- `scripts/release.sh` creates a GitHub release for every tag it pushes, for the project tag (`0.9.0`), the Node.js client tag (`pidgey-client-v<version>`) and the CLI tag (`pidgey-cli-v<version>`).
- The release is created after its tag is on origin, in the tag step of the script.
- A release that already exists for a tag is left as it is, so a resumed run does not fail.

Out of scope:
- Backfilling the releases of past versions (for example `0.8.0`, `pidgey-client-v0.1.0`, `pidgey-cli-v0.1.0`). This issue only covers releases made by the script from now on.
- Changing the CircleCI pipelines. They do not create releases today and are not changed by this issue.

### Release notes and title

Use GitHub's generated notes (`gh release create --generate-notes`). The existing releases (`0.7.2`, `0.9.0`, `pidgey-cli-v0.2.0`) all carry this format. No README or changelog file is needed. The title is the tag name.

The same format is used for the project and client releases. Only the tag and the title change per target.

### Who creates the release

`scripts/release.sh`, not the CircleCI publish pipeline. The script already pushes the tags and knows the release it is making. No CircleCI configuration creates GitHub releases today, and the pipelines still run on the tag as before.

### Rollout

The script is first tested on the Node.js client release, then on the CLI release. The project release (`0.9.0`) was created by hand before this change.

### Edge cases

- A resumed run where the tag is already on origin but the release is missing still creates the release. The release step is separate from the tag push, so it runs for every target of the run.
- A resumed run where the release already exists is skipped, with a message saying so.
- The release is created with `--verify-tag`, so it fails if the tag is missing on origin instead of creating the tag itself.
- If `gh release create` fails after the tag is pushed, the script stops with an error naming the release that is missing. A later run creates it, because the step is idempotent.

### Backward compatibility

Existing tags and releases are not changed. The script's output gains one line per target. No other behavior changes.

### Testing strategy

The release scripts have no automated tests, so this issue adds none. Verification is:
- `shellcheck` on the changed scripts, as the existing `# shellcheck` directives in `scripts/release/*.sh` already expect;
- on the Node.js client release, then the CLI release: each new tag has a release with generated notes and the tag as its title;
- a resumed run after a removed release, to confirm the missing release is created and an existing one is skipped.

### Performance and security

No meaningful load or latency impact: one extra `gh` call per target. The script already requires `gh` in preflight, so no new dependency is added. The release is created with the same `gh` authentication the script already uses to open and merge the release PR.
