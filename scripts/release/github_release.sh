#!/usr/bin/env bash
#
# GitHub release of a pushed tag, of scripts/release.sh. Meant to be SOURCED:
# it reads ROOT and uses stop (checks.sh).

# Succeeds when GitHub has a release of <tag>.
release_exists() {
  (
    cd "$ROOT" &&
      gh release view "$1" >/dev/null 2>&1
  )
}

# Creates the GitHub release of <tag>, titled with it and with the generated
# notes, unless it exists. The tag must be on origin: gh never creates it.
create_github_release() {
  local tag="$1" manual

  if release_exists "$tag"; then
    echo "The GitHub release $tag already exists, it is left as it is."
    return 0
  fi

  manual="gh release create $tag --verify-tag --generate-notes --title $tag"

  (
    cd "$ROOT" &&
      gh release create "$tag" --verify-tag --generate-notes --title "$tag"
  ) || stop 1 "Could not create the GitHub release $tag. Its tag is on origin.
A run of scripts/release.sh that still has a tag to push creates it. Once every
tag is on origin, create it with: $manual"

  echo "Created the GitHub release $tag."
}
