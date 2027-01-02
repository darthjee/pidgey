#!/usr/bin/env bash
#
# release.sh — release pidgey and/or its client packages.
#
# Run scripts/release.sh --help for the usage.
#
# The per-concern logic lives in scripts/release/*.sh. It prepares and pushes
# the release branch, opens (or resumes) its pull request, waits for it to be
# green, squash merges it, waits for CI on the merge commit in main and tags
# that commit once per target, waiting for the library on npm before the CLI
# tag, and creates the GitHub release of each tag. A merged release PR lacking a
# tag or a GitHub release is resumed at the wait for main.
#
# The script checks out other commits while running, so everything it needs is
# sourced first and its body is in main, parsed in full before the first
# checkout.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# ROOT is read by the sourced scripts.
# shellcheck disable=SC2034
ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"

# shellcheck source-path=SCRIPTDIR source=bump-version/lib.sh
source "$SCRIPT_DIR/bump-version/lib.sh"
# shellcheck source-path=SCRIPTDIR source=bump-version/project.sh
source "$SCRIPT_DIR/bump-version/project.sh"
# shellcheck source-path=SCRIPTDIR source=bump-version/nodejs-client.sh
source "$SCRIPT_DIR/bump-version/nodejs-client.sh"
# shellcheck source-path=SCRIPTDIR source=bump-version/cli.sh
source "$SCRIPT_DIR/bump-version/cli.sh"
# shellcheck source-path=SCRIPTDIR source=bump-version/python-client.sh
source "$SCRIPT_DIR/bump-version/python-client.sh"
# shellcheck source-path=SCRIPTDIR source=release/args.sh
source "$SCRIPT_DIR/release/args.sh"
# shellcheck source-path=SCRIPTDIR source=release/summary.sh
source "$SCRIPT_DIR/release/summary.sh"
# shellcheck source-path=SCRIPTDIR source=release/preflight.sh
source "$SCRIPT_DIR/release/preflight.sh"
# shellcheck source-path=SCRIPTDIR source=release/checks.sh
source "$SCRIPT_DIR/release/checks.sh"
# shellcheck source-path=SCRIPTDIR source=release/resume.sh
source "$SCRIPT_DIR/release/resume.sh"
# shellcheck source-path=SCRIPTDIR source=release/resume_merged.sh
source "$SCRIPT_DIR/release/resume_merged.sh"
# shellcheck source-path=SCRIPTDIR source=release/branch.sh
source "$SCRIPT_DIR/release/branch.sh"
# shellcheck source-path=SCRIPTDIR source=release/pr.sh
source "$SCRIPT_DIR/release/pr.sh"
# shellcheck source-path=SCRIPTDIR source=release/merge.sh
source "$SCRIPT_DIR/release/merge.sh"
# shellcheck source-path=SCRIPTDIR source=release/main_ci.sh
source "$SCRIPT_DIR/release/main_ci.sh"
# shellcheck source-path=SCRIPTDIR source=release/publish_wait.sh
source "$SCRIPT_DIR/release/publish_wait.sh"
# shellcheck source-path=SCRIPTDIR source=release/tags.sh
source "$SCRIPT_DIR/release/tags.sh"
# shellcheck source-path=SCRIPTDIR source=release/github_release.sh
source "$SCRIPT_DIR/release/github_release.sh"

main() {
  parse_args "$@"
  preflight
  resume_merged_pr

  # A resumed merged PR only needs the wait for main, the tags and releases.
  if [[ "$PR_MERGED" != "true" ]]; then
    resume_open_pr

    # An empty PR_URL means nothing was resumed.
    if [[ -z "$PR_URL" ]]; then
      prepare_release_branch
      open_release_pr "release/$(build_summary "$PROJECT_VERSION" "$NODEJS_CLIENT_VERSION" "$PYTHON_CLIENT_VERSION" "$CLI_VERSION")"
    fi

    poll_release_pr

    if [[ "$PR_MERGED" != "true" ]]; then
      confirm_merge
      merge_release_pr
    fi
  fi

  read_merge_commit
  wait_for_main
  tag_release
}

# On one line so bash never reads past it from the file, which a checkout may
# have replaced.
# shellcheck disable=SC2317
{ main "$@"; exit; }
