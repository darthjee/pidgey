# Wire the entrypoint and resume

- `resume_open_pr`: on a match, set the PR URL and summary, fill the `*_VERSION` globals from `HEAD_*`, and return instead of failing. `--dry-run` still exits `0`.
- `main`: after preflight and resume, run `prepare_release_branch` and open the PR only when nothing was resumed; then poll, confirm, merge and wait for `main`. End by reporting the green merge commit, saying tagging is not implemented, and exiting `1`.
- Source the new files before the first checkout, and keep the whole flow inside `main`.
- Update the header comments that say the PR and merge steps are not implemented.

Test with `shellcheck`, `--dry-run`, and sample lines through the classification: no `main` check, `main` passed, Codacy failing or pending, another check failing.

Relies on: [Release flow](docs/agents/specs/release-script.md#release-flow), [Testing](docs/agents/specs/release-script.md#testing)

## Files to Change
- `scripts/release.sh` — source and call the new steps
- `scripts/release/resume.sh` — continue with a matching open PR
