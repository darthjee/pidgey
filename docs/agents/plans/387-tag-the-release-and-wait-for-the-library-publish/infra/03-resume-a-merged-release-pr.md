# Resume a merged release PR

Add `resume_merged_pr` (in `scripts/release/resume.sh`, or a sibling file if it grows too large) and run it before `resume_open_pr`.

- List with `gh pr list --state merged --base main --limit 1000`, dropping cross-repository PRs; keep the heads `parse_release_head` accepts. A failed `gh` or `git ls-remote` query exits `1`.
- A target is pending when its tag is not on `origin` and no tag of that target on `origin` has an equal or higher version (compare the three numbers in bash, base 10). Among merged PRs with the same target pending, only the highest version counts.
- A pending PR is ignored when the request names an explicit higher version for every one of its pending targets.
- Resume the remaining pending PR whose full target set matches the request (`head_matches_request`). If none matches, exit `1`, naming each pending PR, its missing tags and the flags that finish it.
- On resume: set `PR_URL`, `PR_MERGED=true` and the versions; remove superseded targets (tag absent, higher one present) from `TARGETS` and say so. Keep the library version set, so a combined release still waits for it before the `cli` tag.
- `--dry-run` reports the pending PR and exits `0`.
- In `main`, a merged resume skips `resume_open_pr`, the branch, PR and poll (which resets `PR_MERGED`) and the merge confirmation, then continues at `read_merge_commit` and `wait_for_main`.

Relies on: [Release flow](../../../specs/release-script.md#release-flow)

## Files to Change
- `scripts/release/resume.sh` — merged-PR detection and matching
- `scripts/release.sh` — new order in `main`
