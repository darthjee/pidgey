#!/usr/bin/env bash
#
# nodejs-client target of scripts/bump-version.sh (pidgey-client). Meant to be SOURCED.
#   - clients/nodejs/package.json   ("version" field)
#   - clients/nodejs/lib/version.js (VERSION constant)
#   - clients/nodejs/CHANGELOG.md   (## X.Y.Z heading)
#   - clients/cli/yarn.lock         (the file:../nodejs entry)

NODEJS_DIR="$ROOT/clients/nodejs"
CLI_LOCK="$ROOT/clients/cli/yarn.lock"

nodejs_client_default_version() {
  next_patch_version "$(package_version "$NODEJS_DIR/package.json")"
}

bump_nodejs_client() {
  local version="$1"

  set_package_version "$NODEJS_DIR/package.json" "$version"
  set_version_constant "$NODEJS_DIR/lib/version.js" "$version"
  bump_changelog "$NODEJS_DIR/CHANGELOG.md" "$version"

  require_in_file '"pidgey-client@file:../nodejs":' "$CLI_LOCK"
  replace_in_file \
    "/^\"pidgey-client@file:\.\.\/nodejs\":\$/{n;s|version \".*\"|version \"${version}\"|;}" \
    "$CLI_LOCK"

  if [[ "$CHECK_ONLY" != "true" ]]; then
    echo "Bumped nodejs-client to $version"
  fi
}
