#!/usr/bin/env bash
#
# Opening and polling the release PR of scripts/release.sh. Meant to be
# SOURCED: it reads ROOT, TARGETS and the versions of args.sh, and uses fail
# (preflight.sh), build_summary (summary.sh) and stop and classify_checks
# (checks.sh).
#
# The PR_* globals are read by the other sourced scripts.
# shellcheck disable=SC2034

# Seconds between two queries, and the longest a wait may take
POLL_INTERVAL=30
POLL_TIMEOUT=1800

# Head commit seen green, empty when the PR was merged by someone else
PR_HEAD=""
# "true" when the PR is already merged
PR_MERGED="false"

# Prints "- <target> <version>" for each target being released.
release_target_list() {
  local target version

  for target in $TARGETS; do
    case "$target" in
      project) version="$PROJECT_VERSION" ;;
      nodejs-client) version="$NODEJS_CLIENT_VERSION" ;;
      python-client) version="$PYTHON_CLIENT_VERSION" ;;
      cli) version="$CLI_VERSION" ;;
    esac
    printf -- '- %s %s\n' "$target" "$version"
  done
}

# Opens the PR of the release branch <branch> into main and sets PR_URL.
open_release_pr() {
  local branch="$1" title output

  title="Release $(build_summary "$PROJECT_VERSION" "$NODEJS_CLIENT_VERSION" \
    "$PYTHON_CLIENT_VERSION" "$CLI_VERSION")"

  output="$(
    cd "$ROOT" &&
      gh pr create --base main --head "$branch" --title "$title" \
        --body "$(release_target_list)"
  )" || fail "Could not open the PR of $branch."

  PR_URL="$(printf '%s\n' "$output" | tail -n 1)"
  [[ -n "$PR_URL" ]] || fail "gh did not print the URL of the new PR."

  printf 'Opened %s\n' "$PR_URL"
}

# Prints "<state><tab><mergeable><tab><mergeStateStatus><tab><head>" of the
# PR, then one line per check as classify_checks reads them.
query_release_pr() {
  (
    cd "$ROOT" &&
      gh pr view "$PR_URL" \
        --json state,mergeable,mergeStateStatus,statusCheckRollup,headRefOid \
        --jq '([.state, .mergeable, .mergeStateStatus, .headRefOid] | @tsv),
          (.statusCheckRollup[]? |
            if .__typename == "StatusContext"
            then [.context, "status", .state, ""]
            else [.name, "run", .status, (.conclusion // "")]
            end | @tsv)'
  )
}

# Polls the PR at PR_URL until it is green (sets PR_HEAD) or already merged
# (sets PR_MERGED). Stops the script on anything that cannot become green.
poll_release_pr() {
  local output header checks state mergeable merge_state head
  local tab=$'\t' newline=$'\n'
  local deadline=$((SECONDS + POLL_TIMEOUT))
  local last="no successful gh query"

  PR_HEAD=""
  PR_MERGED="false"

  printf 'Waiting for the checks of %s\n' "$PR_URL"

  while true; do
    # A failed query is retried, and never read as green.
    if output="$(query_release_pr)" && [[ -n "$output" ]]; then
      header="${output%%"$newline"*}"
      checks=""
      if [[ "$output" == *"$newline"* ]]; then
        checks="${output#*"$newline"}"
      fi

      IFS="$tab" read -r state mergeable merge_state head <<<"$header"

      case "$state" in
        MERGED)
          PR_MERGED="true"
          echo "The PR is already merged."
          return 0
          ;;
        CLOSED) stop 5 "The PR was closed without being merged." ;;
      esac

      if [[ "$mergeable" == "CONFLICTING" || "$merge_state" == "DIRTY" ]]; then
        stop 4 "The PR has merge conflicts: the release branch needs rebasing."
      fi

      classify_checks "$checks"

      if [[ "$CHECKS_RESULT" == "red" ]]; then
        stop 3 "Failing checks: $CHECKS_FAILED"
      fi

      if [[ "$CHECKS_RESULT" == "green" ]]; then
        case "$merge_state" in
          CLEAN | UNSTABLE)
            if [[ "$mergeable" == "MERGEABLE" ]]; then
              PR_HEAD="$head"
              echo "The PR is green."
              return 0
            fi
            ;;
          UNKNOWN) ;;
          *)
            if [[ "$mergeable" != "UNKNOWN" ]]; then
              stop 5 "The PR cannot be merged: mergeStateStatus is $merge_state."
            fi
            ;;
        esac
      fi

      last="mergeable $mergeable, mergeStateStatus $merge_state, pending: ${CHECKS_PENDING:-none}"
    fi

    if [[ $SECONDS -ge $deadline ]]; then
      stop 5 "Timed out waiting for the PR. Last seen: $last"
    fi
    sleep "$POLL_INTERVAL"
  done
}
