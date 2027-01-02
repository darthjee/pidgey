# Refuse an already tagged version

In a new release (not a resume), stop when the tag of the resolved `python-client` version is
already on `origin`, whether the version was given or defaulted. Otherwise the release PR would be
merged and `check_tag_conflicts` would then block every tag of the run.

Add a function (e.g. `require_untagged_python_client`) that returns at once when
`RELEASE_PYTHON_CLIENT` is not `true`, and otherwise calls `read_remote_tags` and `fail`s with the
message of the shared contracts when
`remote_tag_commit "$(tag_name python-client "$PYTHON_CLIENT_VERSION")"` is not empty.

Call it in `prepare_release_branch` right after `resolve_versions`, before
`checkout_release_branch`. That function only runs when neither resume path applied, and runs
before the `--dry-run` exit, so resumes are unaffected and dry runs refuse too.
`read_remote_tags` must be called here: `resume_merged_pr` only calls it when merged PRs exist.

## Files to Change

- `scripts/release/branch.sh`: the function and its call; mention in the header comment that it
  uses `read_remote_tags`, `remote_tag_commit` and `tag_name` (`tags.sh`).
