#!/usr/bin/env bash
#
# Preflight of scripts/release.sh: nothing is changed unless the working tree
# is clean, gh is installed and origin can be fetched. Meant to be SOURCED:
# it reads ROOT.

# Prints <message> to stderr and exits with the generic failure code.
fail() {
  printf '%s\n' "$1" >&2
  exit 1
}

# Fails when the working tree has any change, untracked files included.
require_clean_tree() {
  local status

  status="$(git -C "$ROOT" status --porcelain --untracked-files=normal)" ||
    fail "git status failed."

  if [[ -n "$status" ]]; then
    printf '%s\n' "$status" >&2
    fail "The working tree is not clean. Commit or remove the changes above first."
  fi
}

preflight() {
  require_clean_tree

  command -v gh >/dev/null 2>&1 || fail "gh is required and was not found."

  git -C "$ROOT" fetch --prune origin || fail "git fetch from origin failed."
}
