# Preflight and resume detection

Relies on: [Release flow](../../../specs/release-script.md#release-flow) steps 1 and 2, [Failure handling](../../../specs/release-script.md#failure-handling)

- Preflight: fail when `git status --porcelain` prints anything (untracked included), then `git fetch --prune origin`. A missing or failing `git fetch` or `gh` exits `1`.
- Summary helpers: build `<summary>` as `project-X.Y.Z`, `nodejs-client-X.Y.Z`, `cli-X.Y.Z` in that order joined by `-`, and parse it back. To parse, require the `release/` prefix, prepend `-` to the rest and match exactly `^(-project-V)?(-nodejs-client-V)?(-cli-V)?$` (V = `[0-9]+\.[0-9]+\.[0-9]+`), non-empty.
- Open PRs: `gh pr list --state open --base main --limit 1000 --json number,url,headRefName,isCrossRepository`, dropping cross-repository ones. A failed call is an error, never "no PR". Ignore heads that do not parse.
- More than one open release PR: list them all and exit `1`.
- One PR: it matches when the target set equals the requested one and each explicit version is equal. No match: name the PR and exit `1`. Match: report it; with `--dry-run` exit `0`, otherwise say the remaining steps are not implemented and exit `1`. Change nothing in either case.

## Files to Change
- `scripts/release/summary.sh` — build and parse the release branch name.
- `scripts/release/preflight.sh` — clean tree check and fetch.
- `scripts/release/resume.sh` — open release PR detection and matching.
