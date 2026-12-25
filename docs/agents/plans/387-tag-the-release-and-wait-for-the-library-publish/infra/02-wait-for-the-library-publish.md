# Wait for the library publish

Add `scripts/release/publish_wait.sh` and call it from `tag_release` before handling the `cli` tag, when the release has both client targets and the `cli` tag is not yet on `origin` (also when the library tag was skipped).

- Poll `npm view pidgey-client@X.Y.Z version --prefer-online --registry https://registry.npmjs.org/` every `POLL_INTERVAL`, for up to `POLL_TIMEOUT`.
- Published only when stdout equals `X.Y.Z`. A non-zero exit or empty output keeps polling.
- On timeout, exit `6` through `stop`, printing the pushed library tag, the withheld CLI tag and the `npm view` command.
- The `cli` confirmation comes after the wait.
- In `preflight`, require `npm` when both client targets are requested, next to the `gh` check.

Relies on: [Tagging](../../../specs/release-script.md#tagging), [Failure handling](../../../specs/release-script.md#failure-handling)

## Files to Change
- `scripts/release/publish_wait.sh` — new: the npm wait
- `scripts/release/tags.sh` — call it before the `cli` tag
- `scripts/release/preflight.sh` — require `npm` for a combined client release
- `scripts/release.sh` — source the new file
