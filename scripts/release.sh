#!/usr/bin/env bash
#
# release.sh — release pidgey and/or its Node.js client packages.
#
# Run scripts/release.sh --help for the usage.
#
# The per-concern logic lives in scripts/release/*.sh. It prepares and pushes
# the release branch; the pull request, merge and tagging steps are not
# implemented yet, so a run that reaches them exits 1.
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
# shellcheck source-path=SCRIPTDIR source=release/args.sh
source "$SCRIPT_DIR/release/args.sh"
# shellcheck source-path=SCRIPTDIR source=release/summary.sh
source "$SCRIPT_DIR/release/summary.sh"
# shellcheck source-path=SCRIPTDIR source=release/preflight.sh
source "$SCRIPT_DIR/release/preflight.sh"
# shellcheck source-path=SCRIPTDIR source=release/resume.sh
source "$SCRIPT_DIR/release/resume.sh"
# shellcheck source-path=SCRIPTDIR source=release/branch.sh
source "$SCRIPT_DIR/release/branch.sh"

main() {
  parse_args "$@"
  preflight
  resume_open_pr
  prepare_release_branch

  fail "The remaining release steps are not implemented yet."
}

# On one line so bash never reads past it from the file, which a checkout may
# have replaced.
# shellcheck disable=SC2317
{ main "$@"; exit; }
