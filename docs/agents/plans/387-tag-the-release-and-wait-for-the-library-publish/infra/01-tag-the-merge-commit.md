# Tag the merge commit

Add `scripts/release/tags.sh` with `tag_release`, and call it after `wait_for_main` in place of the "tagging is not implemented yet" stop. Update the header comment of `scripts/release.sh`.

- Tag name per target: `X.Y.Z`, `pidgey-client-vX.Y.Z`, `pidgey-cli-vX.Y.Z`. Follow `TARGETS` (already `project`, `nodejs-client`, `cli`), iterating with `for`, so `read` keeps the real stdin.
- `git fetch origin` first: the merge commit is newer than the preflight fetch.
- Read remote tags once with `git ls-remote --tags origin`, preferring the peeled `^{}` commit. A failed query stops the run (exit `1`), and is never read as "no tags".
- Before any push, check every tag of the run, on `origin` and locally: one on another commit stops with exit `1`.
- Per tag: skip it when on `origin`; else confirm (`y`/`yes`, unless `--yes`; declined or no input exits `1`), create it lightweight with `git tag --no-sign` if not already local, and `git push origin refs/tags/<tag>`. A failed push exits `1` naming the tag.
- After the last tag, list them, say to watch CircleCI, and exit `0`.

Relies on: [Tagging](../../../specs/release-script.md#tagging), [Failure handling](../../../specs/release-script.md#failure-handling)

## Files to Change
- `scripts/release/tags.sh` — new: tag names, remote and local checks, confirmation, push
- `scripts/release.sh` — source it, call `tag_release`, update the header comment
