# Confirm, merge and wait for main

**Confirm** unless `--yes`: show targets, versions and PR URL, then `read -r`. Only `y` or `yes` continues. EOF or anything else exits `1`.

**Merge**: `gh pr merge <url> --squash --match-head-commit <sha>`, without `--delete-branch`. On failure exit `5`.

**Merge commit**: read `mergeCommit.oid` with `gh pr view`, retrying while empty. Keep it in a global for tagging (#387).

**Wait for `main`**, every 30 s for up to 30 min: read `repos/{owner}/{repo}/commits/<sha>/check-runs` and `.../status` with `gh api --paginate`, upper-case the values, and classify them with step 02's rule. Red exits `3`, timeout exits `5`. A failed query is retried. Both print the PR URL.

Relies on: [Release flow](docs/agents/specs/release-script.md#release-flow), [Failure handling](docs/agents/specs/release-script.md#failure-handling)

## Files to Change
- `scripts/release/merge.sh` — new: confirmation and merge
- `scripts/release/main_ci.sh` — new: wait for the merge commit
