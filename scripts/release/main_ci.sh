#!/usr/bin/env bash
#
# The wait for CI on the merge commit in main, of scripts/release.sh. Meant to
# be SOURCED: it reads ROOT, MERGE_COMMIT (merge.sh) and the polling constants
# of pr.sh, and uses stop and classify_checks (checks.sh).

# Prints one line per check run and per commit status of <sha>, as
# classify_checks reads them. Fails when either query fails.
query_commit_checks() {
  local sha="$1"

  (
    cd "$ROOT" &&
      gh api --paginate "repos/{owner}/{repo}/commits/$sha/check-runs?per_page=100" \
        --jq '.check_runs[] |
          [.name, "run", (.status | ascii_upcase), ((.conclusion // "") | ascii_upcase)] | @tsv' &&
      gh api --paginate "repos/{owner}/{repo}/commits/$sha/status?per_page=100" \
        --jq '.statuses[] | [.context, "status", (.state | ascii_upcase), ""] | @tsv'
  )
}

# Returns when CI on MERGE_COMMIT is green. Stops the script when it is red or
# takes too long.
wait_for_main() {
  local checks
  local deadline=$((SECONDS + POLL_TIMEOUT))
  local last="no successful gh query"

  printf 'Waiting for the checks of %s in main\n' "$MERGE_COMMIT"

  while true; do
    # A failed query is retried, and never read as green.
    if checks="$(query_commit_checks "$MERGE_COMMIT")"; then
      classify_checks "$checks"

      case "$CHECKS_RESULT" in
        green)
          echo "main is green."
          return 0
          ;;
        red) stop 3 "Failing checks on $MERGE_COMMIT in main: $CHECKS_FAILED" ;;
      esac

      last="pending: $CHECKS_PENDING"
    fi

    if [[ $SECONDS -ge $deadline ]]; then
      stop 5 "Timed out waiting for $MERGE_COMMIT in main. Last seen: $last"
    fi
    sleep "$POLL_INTERVAL"
  done
}
