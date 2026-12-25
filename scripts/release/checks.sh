#!/usr/bin/env bash
#
# CI check classification and the stop helper of scripts/release.sh. Meant to
# be SOURCED. It makes no gh call, so it can be fed sample lines.
#
# The CHECKS_* globals are read by the other sourced scripts.
# shellcheck disable=SC2034

# URL of the release PR, printed by stop
PR_URL=""

# "red", "green" or "pending", set by classify_checks
CHECKS_RESULT=""
# Names of the failing and of the pending checks, comma separated
CHECKS_FAILED=""
CHECKS_PENDING=""

# Prints <reason> and the PR URL to stderr and exits with <code>.
stop() {
  local code="$1" reason="$2"

  printf '%s\n' "$reason" >&2
  if [[ -n "$PR_URL" ]]; then
    printf 'Pull request: %s\n' "$PR_URL" >&2
  fi
  exit "$code"
}

# Prints "pass", "fail" or "pending" for a check of <kind> ("run", a check
# run, or "status", a status context).
check_outcome() {
  local kind="$1" status="$2" conclusion="$3"

  if [[ "$kind" == "status" ]]; then
    case "$status" in
      SUCCESS) echo "pass" ;;
      PENDING | EXPECTED) echo "pending" ;;
      *) echo "fail" ;;
    esac
    return 0
  fi

  if [[ "$status" != "COMPLETED" ]]; then
    echo "pending"
    return 0
  fi

  case "$conclusion" in
    SUCCESS | NEUTRAL | SKIPPED) echo "pass" ;;
    *) echo "fail" ;;
  esac
}

# Classifies the checks of <lines>, one
# "<name><tab><kind><tab><status><tab><conclusion>" per line, into the
# CHECKS_* globals. Codacy checks are ignored. Green needs a successful check
# run named "main" and nothing failing or pending.
classify_checks() {
  local name kind status conclusion upper main_passed="false"
  local tab=$'\t'

  CHECKS_RESULT=""
  CHECKS_FAILED=""
  CHECKS_PENDING=""

  while IFS="$tab" read -r name kind status conclusion; do
    [[ -n "$name" ]] || continue
    [[ "$name" != Codacy* ]] || continue

    case "$(check_outcome "$kind" "$status" "$conclusion")" in
      pass)
        if [[ "$name" == "main" && "$kind" == "run" && "$conclusion" == "SUCCESS" ]]; then
          main_passed="true"
        fi
        ;;
      fail) CHECKS_FAILED="${CHECKS_FAILED:+$CHECKS_FAILED, }$name" ;;
      pending) CHECKS_PENDING="${CHECKS_PENDING:+$CHECKS_PENDING, }$name" ;;
    esac
  done <<<"$1"

  if [[ -n "$CHECKS_FAILED" ]]; then
    CHECKS_RESULT="red"
  elif [[ -n "$CHECKS_PENDING" ]]; then
    CHECKS_RESULT="pending"
  elif [[ "$main_passed" == "true" ]]; then
    CHECKS_RESULT="green"
  else
    CHECKS_RESULT="pending"
    CHECKS_PENDING="a successful main check run"
  fi
}
