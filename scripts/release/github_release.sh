#!/usr/bin/env bash
#
# GitHub release of a pushed tag, of scripts/release.sh. Meant to be SOURCED:
# it reads ROOT and uses stop (checks.sh).

# Succeeds when GitHub has no release of <tag>, fails when it has one. Stops the
# script on any other query failure: it is never read as "no release".
release_missing() {
  local output

  output="$(cd "$ROOT" && gh release view "$1" 2>&1)" && return 1
  [[ "$output" != *"release not found"* ]] || return 0

  stop 1 "Could not query the GitHub release $1: $output"
}

# Creates the GitHub release of <tag>, titled with it and with the generated
# notes, unless it exists. The tag must be on origin: gh never creates it.
create_github_release() {
  local tag="$1" manual

  if ! release_missing "$tag"; then
    echo "The GitHub release $tag already exists, it is left as it is."
    return 0
  fi

  manual="gh release create $tag --verify-tag --generate-notes --title $tag"

  (
    cd "$ROOT" &&
      gh release create "$tag" --verify-tag --generate-notes --title "$tag"
  ) || stop 1 "Could not create the GitHub release $tag. Its tag is on origin.
A later run of scripts/release.sh for the same targets creates it, or create it
with: $manual"

  echo "Created the GitHub release $tag."
}
