#!/usr/bin/env bash
#
# Shared helpers of scripts/bump-version.sh. Meant to be SOURCED.

# When "true", bumps only run their checks (missing lines/headings) and write
# nothing, so every check passes before any file changes.
CHECK_ONLY="false"

# Exit with an error unless $1 is in X.Y.Z format
validate_semver() {
  if ! [[ "$1" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "Error: version must be in X.Y.Z format" >&2
    exit 1
  fi
}

# Prints X.Y.(Z+1) for X.Y.Z
next_patch_version() {
  local major minor patch
  IFS='.' read -r major minor patch <<< "$1"
  echo "${major}.${minor}.$((patch + 1))"
}

# Prints the top-level "version" of a package.json
package_version() {
  sed -n 's/^  "version": "\([0-9.]*\)".*/\1/p' "$1" | head -1
}

# Exits with an error unless <file> contains the fixed string <text>.
require_in_file() {
  local text="$1" file="$2"

  if ! grep -qF -- "$text" "$file"; then
    echo "Error: ${file#"$ROOT"/} has no \"$text\"" >&2
    exit 1
  fi
}

# Applies the sed <expression> to <file>, unless only checking.
replace_in_file() {
  if [[ "$CHECK_ONLY" == "true" ]]; then
    return 0
  fi

  sed -i.bak "$1" "$2"
  rm -f "$2.bak"
}

# Sets the top-level "version" of <package.json> to <version>.
set_package_version() {
  local file="$1" version="$2"

  require_in_file '  "version": "' "$file"
  replace_in_file "s|^  \"version\": \"[0-9.]*\"|  \"version\": \"${version}\"|" "$file"
}

# Sets the VERSION constant of a version.js to <version>.
set_version_constant() {
  local file="$1" version="$2"

  require_in_file "export const VERSION = '" "$file"
  replace_in_file "s|^export const VERSION = '[0-9.]*';|export const VERSION = '${version}';|" "$file"
}

# Renames "## Unreleased" of <changelog> to "## <version>" and adds a new,
# empty "## Unreleased" above it. Does nothing when "## <version>" exists.
bump_changelog() {
  local file="$1" version="$2"

  if grep -qE "^## ${version}( - .*)?\$" "$file"; then
    return 0
  fi

  require_in_file "## Unreleased" "$file"
  replace_in_file "s|^## Unreleased\$|## Unreleased\\
\\
## ${version}|" "$file"
}
