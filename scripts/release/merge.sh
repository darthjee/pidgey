#!/usr/bin/env bash
#
# Confirmation and squash merge of the release PR of scripts/release.sh. Meant
# to be SOURCED: it reads ROOT, ASSUME_YES, PR_URL, PR_HEAD and the polling
# constants of pr.sh, and uses release_target_list (pr.sh) and stop
# (checks.sh).
#
# The MERGE_COMMIT global is read by the other sourced scripts.
# shellcheck disable=SC2034

# Commit of the merged PR on main, the one to tag
MERGE_COMMIT=""

# Returns when the merge is confirmed, or with --yes. Otherwise stops.
confirm_merge() {
  local answer=""

  if [[ "$ASSUME_YES" == "true" ]]; then
    return 0
  fi

  printf 'About to squash merge %s into main, releasing:\n' "$PR_URL"
  release_target_list
  printf 'Merge it? [y/N] '

  if ! read -r answer; then
    echo
    stop 1 "No input to read a confirmation from: not merged."
  fi

  case "$answer" in
    y | yes) return 0 ;;
    *) stop 1 "Not confirmed: not merged." ;;
  esac
}

# Squash merges the PR, only if its head is still PR_HEAD. The release branch
# is not deleted.
merge_release_pr() {
  (
    cd "$ROOT" &&
      gh pr merge "$PR_URL" --squash --match-head-commit "$PR_HEAD"
  ) || stop 5 "The merge was refused or failed (see the gh output above)."

  echo "Merged the PR."
}

# Sets MERGE_COMMIT from the merged PR, retrying while it is not known yet.
read_merge_commit() {
  local sha
  local deadline=$((SECONDS + POLL_TIMEOUT))

  MERGE_COMMIT=""

  while true; do
    if sha="$(
      cd "$ROOT" &&
        gh pr view "$PR_URL" --json mergeCommit --jq '.mergeCommit.oid // ""'
    )" && [[ -n "$sha" ]]; then
      MERGE_COMMIT="$sha"
      return 0
    fi

    if [[ $SECONDS -ge $deadline ]]; then
      stop 5 "Timed out waiting for the merge commit of the PR."
    fi
    sleep "$POLL_INTERVAL"
  done
}
