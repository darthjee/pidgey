#!/usr/bin/env bash
#
# Usage, argument parsing and validation of scripts/release.sh. Meant to be
# SOURCED: it reads SCRIPT_DIR.
#
# The globals below hold the parsed request and are read by the other
# sourced scripts.
# shellcheck disable=SC2034

# "true" for each requested target
RELEASE_PROJECT="false"
RELEASE_NODEJS_CLIENT="false"
RELEASE_PYTHON_CLIENT="false"
RELEASE_CLI="false"

# Explicit version of each target, empty when omitted
PROJECT_VERSION=""
NODEJS_CLIENT_VERSION=""
PYTHON_CLIENT_VERSION=""
CLI_VERSION=""

# Requested targets, space separated, always in the release order
TARGETS=""

ASSUME_YES="false"
DRY_RUN="false"

usage() {
  cat <<'USAGE'
Usage:
  scripts/release.sh [--project [X.Y.Z]] [--cli [X.Y.Z]] [--nodejs-client [X.Y.Z]] [--python-client [X.Y.Z]] [--yes] [--dry-run]
  scripts/release.sh --help
  scripts/release.sh

Targets (at least one is required; they can be combined):
  --project [X.Y.Z]        release the project itself
                           (default: README's "Next Release" version)
  --cli [X.Y.Z]            release the pidgey-cli npm package
                           (default: its next patch version)
  --nodejs-client [X.Y.Z]  release the pidgey-client npm package
                           (default: its next patch version)
  --python-client [X.Y.Z]  release the pidgey-client PyPI package
                           (default: its next patch version)

Options:
  --yes      skip the merge and tag confirmation prompts
  --dry-run  stop after the local commit: no push, PR, merge or tag
  --help     print this usage and exit
USAGE
}

# Prints <message> to stderr and exits with the argument error code.
argument_error() {
  printf '%s\n' "$1" >&2
  exit 2
}

# Succeeds when $1 is a version bump-version.sh would accept. Runs in a
# subshell because validate_semver exits on failure.
valid_version() {
  (
    # shellcheck source-path=SCRIPTDIR source=../bump-version/lib.sh
    source "$SCRIPT_DIR/bump-version/lib.sh"
    validate_semver "$1"
  ) 2>/dev/null
}

# Records the target of <flag>, with its <version> (empty when omitted).
add_target() {
  local flag="$1" version="$2" seen

  case "$flag" in
    --project) seen="$RELEASE_PROJECT" ;;
    --nodejs-client) seen="$RELEASE_NODEJS_CLIENT" ;;
    --python-client) seen="$RELEASE_PYTHON_CLIENT" ;;
    --cli) seen="$RELEASE_CLI" ;;
  esac

  if [[ "$seen" == "true" ]]; then
    argument_error "$flag given more than once. See --help."
  fi

  case "$flag" in
    --project)
      RELEASE_PROJECT="true"
      PROJECT_VERSION="$version"
      ;;
    --nodejs-client)
      RELEASE_NODEJS_CLIENT="true"
      NODEJS_CLIENT_VERSION="$version"
      ;;
    --python-client)
      RELEASE_PYTHON_CLIENT="true"
      PYTHON_CLIENT_VERSION="$version"
      ;;
    --cli)
      RELEASE_CLI="true"
      CLI_VERSION="$version"
      ;;
  esac
}

# Fills TARGETS from the requested targets, in the release order.
order_targets() {
  TARGETS=""

  if [[ "$RELEASE_PROJECT" == "true" ]]; then
    TARGETS="project"
  fi
  if [[ "$RELEASE_NODEJS_CLIENT" == "true" ]]; then
    TARGETS="${TARGETS:+$TARGETS }nodejs-client"
  fi
  if [[ "$RELEASE_PYTHON_CLIENT" == "true" ]]; then
    TARGETS="${TARGETS:+$TARGETS }python-client"
  fi
  if [[ "$RELEASE_CLI" == "true" ]]; then
    TARGETS="${TARGETS:+$TARGETS }cli"
  fi
}

# Parses the command line into the globals above. Exits 0 after printing the
# usage, or 2 on the first invalid argument.
parse_args() {
  local arg flag version has_version

  if [[ $# -eq 0 ]]; then
    usage
    exit 0
  fi

  # --help wins over everything else, including invalid arguments.
  for arg in "$@"; do
    if [[ "$arg" == "--help" ]]; then
      usage
      exit 0
    fi
  done

  while [[ $# -gt 0 ]]; do
    case "$1" in
      --project | --nodejs-client | --python-client | --cli)
        flag="$1"
        version=""
        has_version="false"

        # An empty value is taken too, and is a malformed version.
        if [[ $# -gt 1 && "$2" != -* ]]; then
          version="$2"
          has_version="true"
        fi

        add_target "$flag" "$version"

        if [[ "$has_version" == "true" ]]; then
          if ! valid_version "$version"; then
            argument_error "Invalid version for $flag: $version"
          fi
          shift
        fi
        ;;
      --yes) ASSUME_YES="true" ;;
      --dry-run) DRY_RUN="true" ;;
      *) argument_error "Unknown flag: $1. See --help." ;;
    esac
    shift
  done

  order_targets

  if [[ -z "$TARGETS" ]]; then
    argument_error "At least one of --project, --cli, --nodejs-client, --python-client is required. See --help."
  fi
}
