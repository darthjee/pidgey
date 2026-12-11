#!/usr/bin/env bash
#
# cli target of scripts/bump-version.sh (pidgey-cli). Meant to be SOURCED.
#   - clients/cli/package.json   ("version" field)
#   - clients/cli/cli/version.js (VERSION constant)
#   - clients/cli/CHANGELOG.md   (## X.Y.Z heading)
# The CLI's dependency range on the library is derived at pack time.

CLI_DIR="$ROOT/clients/cli"

cli_default_version() {
  next_patch_version "$(package_version "$CLI_DIR/package.json")"
}

bump_cli() {
  local version="$1"

  set_package_version "$CLI_DIR/package.json" "$version"
  set_version_constant "$CLI_DIR/cli/version.js" "$version"
  bump_changelog "$CLI_DIR/CHANGELOG.md" "$version"

  if [[ "$CHECK_ONLY" != "true" ]]; then
    echo "Bumped cli to $version"
  fi
}
