#!/usr/bin/env bash
#
# bump-version.sh — bump the version of pidgey or of one of its clients
# across the places that must stay in sync.
#
# Usage:
#   scripts/bump-version.sh [X.Y.Z]                  # the project
#   scripts/bump-version.sh cli [X.Y.Z]              # pidgey-cli
#   scripts/bump-version.sh nodejs-client [X.Y.Z]    # pidgey-client
#   scripts/bump-version.sh python-client [X.Y.Z]    # pidgey-client (PyPI)
#
# Without a version, the project uses README's current "Next Release" and a
# client uses the next patch of its current package.json (python-client:
# pyproject.toml) version. Plain semver only (X.Y.Z, no "v" prefix).
#
# The per-target logic lives in scripts/bump-version/*.sh. Every check runs
# before any file is written, and re-running a bump is harmless.
#
# This script only edits files — it does not git add/commit/tag anything.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# ROOT and CHECK_ONLY are read by the sourced scripts.
# shellcheck disable=SC2034
ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"

# shellcheck source=bump-version/lib.sh
source "$SCRIPT_DIR/bump-version/lib.sh"
# shellcheck source=bump-version/project.sh
source "$SCRIPT_DIR/bump-version/project.sh"
# shellcheck source=bump-version/nodejs-client.sh
source "$SCRIPT_DIR/bump-version/nodejs-client.sh"
# shellcheck source=bump-version/cli.sh
source "$SCRIPT_DIR/bump-version/cli.sh"
# shellcheck source=bump-version/python-client.sh
source "$SCRIPT_DIR/bump-version/python-client.sh"

usage() {
  echo "Usage: $0 [X.Y.Z] | $0 cli|nodejs-client|python-client [X.Y.Z]" >&2
  exit 1
}

TARGET="project"
REQUESTED_VERSION=""

case $# in
  0) ;;
  1)
    if [[ "$1" =~ ^(cli|nodejs-client|python-client)$ ]]; then
      TARGET="$1"
    else
      REQUESTED_VERSION="$1"
    fi
    ;;
  2)
    [[ "$1" =~ ^(cli|nodejs-client|python-client)$ ]] || usage
    TARGET="$1"
    REQUESTED_VERSION="$2"
    ;;
  *) usage ;;
esac

VERSION="$REQUESTED_VERSION"
if [[ -z "$VERSION" ]]; then
  case "$TARGET" in
    project) VERSION="$(project_default_version)" ;;
    cli) VERSION="$(cli_default_version)" ;;
    nodejs-client) VERSION="$(nodejs_client_default_version)" ;;
    python-client) VERSION="$(python_client_default_version)" ;;
  esac
fi
validate_semver "$VERSION"

run_bump() {
  case "$TARGET" in
    project) bump_project "$VERSION" ;;
    cli) bump_cli "$VERSION" ;;
    nodejs-client) bump_nodejs_client "$VERSION" ;;
    python-client) bump_python_client "$VERSION" ;;
  esac
}

CHECK_ONLY="true"
run_bump

# shellcheck disable=SC2034
CHECK_ONLY="false"
run_bump
