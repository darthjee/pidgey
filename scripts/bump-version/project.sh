#!/usr/bin/env bash
#
# Project target of scripts/bump-version.sh. Meant to be SOURCED.
#   - README.md              (Current Version / Next Release lines)
#   - frontend/package.json  ("version" field)

README="$ROOT/README.md"
FRONTEND_PACKAGE="$ROOT/frontend/package.json"
REPO_SLUG="darthjee/pidgey"

# Version the project defaults to: README's current "Next Release" value.
project_default_version() {
  grep -oE '\*\*Next Release:\*\* \[[0-9]+\.[0-9]+\.[0-9]+' "$README" | grep -oE '[0-9]+\.[0-9]+\.[0-9]+'
}

bump_project() {
  local version="$1"
  local next_release
  next_release="$(next_patch_version "$version")"

  require_in_file "**Current Version:** [" "$README"
  require_in_file "**Next Release:** [" "$README"

  replace_in_file \
    "s|\*\*Current Version:\*\* \[[0-9.]*\](https://github.com/${REPO_SLUG}/releases/tag/[0-9.]*)|\*\*Current Version:\*\* [${version}](https://github.com/${REPO_SLUG}/releases/tag/${version})|" \
    "$README"

  replace_in_file \
    "s|\*\*Next Release:\*\* \[[0-9.]*\](https://github.com/${REPO_SLUG}/compare/[0-9.]*\.\.\.main)|\*\*Next Release:\*\* [${next_release}](https://github.com/${REPO_SLUG}/compare/${version}...main)|" \
    "$README"

  set_package_version "$FRONTEND_PACKAGE" "$version"

  if [[ "$CHECK_ONLY" != "true" ]]; then
    echo "Bumped project to $version (next release: $next_release)"
  fi
}
