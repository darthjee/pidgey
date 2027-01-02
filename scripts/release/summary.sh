#!/usr/bin/env bash
#
# The release <summary>: the name of the release branch is release/<summary>,
# e.g. release/project-1.4.0-cli-2.1.0. Meant to be SOURCED.
#
# The HEAD_* globals are read by the other sourced scripts.
# shellcheck disable=SC2034

# Versions of each target of the last parsed head, empty when absent
HEAD_PROJECT_VERSION=""
HEAD_NODEJS_CLIENT_VERSION=""
HEAD_PYTHON_CLIENT_VERSION=""
HEAD_CLI_VERSION=""

# Prints the summary for the given versions (project, nodejs-client,
# python-client, cli), skipping the empty ones.
build_summary() {
  local summary=""

  if [[ -n "$1" ]]; then
    summary="project-$1"
  fi
  if [[ -n "$2" ]]; then
    summary="${summary:+$summary-}nodejs-client-$2"
  fi
  if [[ -n "$3" ]]; then
    summary="${summary:+$summary-}python-client-$3"
  fi
  if [[ -n "$4" ]]; then
    summary="${summary:+$summary-}cli-$4"
  fi

  printf '%s\n' "$summary"
}

# Parses the branch name <head> into the HEAD_*_VERSION globals. Fails when
# it is not a release head. The pattern is strict, as heads are untrusted.
parse_release_head() {
  local head="$1" rest version pattern

  HEAD_PROJECT_VERSION=""
  HEAD_NODEJS_CLIENT_VERSION=""
  HEAD_PYTHON_CLIENT_VERSION=""
  HEAD_CLI_VERSION=""

  [[ "$head" == release/?* ]] || return 1
  rest="-${head#release/}"

  version='[0-9]+\.[0-9]+\.[0-9]+'
  pattern="^(-project-($version))?(-nodejs-client-($version))?(-python-client-($version))?(-cli-($version))?\$"
  [[ "$rest" =~ $pattern ]] || return 1

  HEAD_PROJECT_VERSION="${BASH_REMATCH[2]}"
  HEAD_NODEJS_CLIENT_VERSION="${BASH_REMATCH[4]}"
  HEAD_PYTHON_CLIENT_VERSION="${BASH_REMATCH[6]}"
  HEAD_CLI_VERSION="${BASH_REMATCH[8]}"
}
