#!/usr/bin/env bash
#
# Detection of an already open release PR. Meant to be SOURCED: it reads
# ROOT, DRY_RUN and the parsed request of args.sh, and uses fail
# (preflight.sh) and parse_release_head (summary.sh).
#
# PR_URL and the *_VERSION globals it sets are read by the other sourced
# scripts.
# shellcheck disable=SC2034

# Prints "<url><tab><head>" of each open PR into main whose head is in this
# repository. The repository is public, so a fork's PR is never considered.
open_prs() {
  (
    cd "$ROOT" &&
      gh pr list --state open --base main --limit 1000 \
        --json number,url,headRefName,isCrossRepository \
        --jq '.[] | select(.isCrossRepository == false) | [.url, .headRefName] | @tsv'
  )
}

# Succeeds when a target is in both the request and the PR with an accepted
# version, or in neither. An omitted version matches any.
target_matches() {
  local requested="$1" version="$2" head_version="$3"

  if [[ "$requested" != "true" ]]; then
    [[ -z "$head_version" ]]
    return
  fi

  [[ -n "$head_version" ]] || return 1
  [[ -z "$version" || "$version" == "$head_version" ]]
}

# Succeeds when the last parsed head matches the request.
head_matches_request() {
  target_matches "$RELEASE_PROJECT" "$PROJECT_VERSION" "$HEAD_PROJECT_VERSION" &&
    target_matches "$RELEASE_NODEJS_CLIENT" "$NODEJS_CLIENT_VERSION" "$HEAD_NODEJS_CLIENT_VERSION" &&
    target_matches "$RELEASE_PYTHON_CLIENT" "$PYTHON_CLIENT_VERSION" "$HEAD_PYTHON_CLIENT_VERSION" &&
    target_matches "$RELEASE_CLI" "$CLI_VERSION" "$HEAD_CLI_VERSION"
}

# Returns when there is no open release PR, leaving PR_URL empty. When the open
# one matches the request, sets PR_URL and the versions of the targets from it
# and returns, or exits 0 on a dry run. Otherwise reports it and exits. Changes
# nothing.
resume_open_pr() {
  local prs url head found="" found_url="" found_head="" count=0

  prs="$(open_prs)" || fail "Could not list the open PRs with gh."

  while IFS=$'\t' read -r url head; do
    parse_release_head "$head" || continue
    count=$((count + 1))
    found="${found}  ${head} ${url}"$'\n'
    found_url="$url"
    found_head="$head"
  done <<<"$prs"

  if [[ $count -eq 0 ]]; then
    return 0
  fi

  if [[ $count -gt 1 ]]; then
    printf 'More than one release PR is open:\n%s' "$found" >&2
    fail "Close all but one of them first."
  fi

  parse_release_head "$found_head"
  if ! head_matches_request; then
    fail "A release PR that does not match the request is open: ${found_head} ${found_url}"
  fi

  printf 'Found the open release PR of this request: %s %s\n' "$found_head" "$found_url"

  if [[ "$DRY_RUN" == "true" ]]; then
    exit 0
  fi

  PR_URL="$found_url"
  PROJECT_VERSION="$HEAD_PROJECT_VERSION"
  NODEJS_CLIENT_VERSION="$HEAD_NODEJS_CLIENT_VERSION"
  PYTHON_CLIENT_VERSION="$HEAD_PYTHON_CLIENT_VERSION"
  CLI_VERSION="$HEAD_CLI_VERSION"
}
