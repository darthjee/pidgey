#!/usr/bin/env bash
#
# python-client target of scripts/bump-version.sh (pidgey-client on PyPI).
# Meant to be SOURCED.
#   - clients/python/pyproject.toml                  ("version" field)
#   - clients/python/src/pidgey_client/_version.py   (__version__ constant)
#   - clients/python/CHANGELOG.md                    (## X.Y.Z heading)

PYTHON_DIR="$ROOT/clients/python"

# Exits with an error unless a line of <file> starts with <text>, which is a
# basic regular expression. Unlike require_in_file, it does not accept lines
# such as "target-version = " or "python_version = ".
python_client_require_line() {
  local text="$1" file="$2"

  if ! grep -q -- "^${text}" "$file"; then
    echo "Error: ${file#"$ROOT"/} has no line starting with \"$text\"" >&2
    exit 1
  fi
}

python_client_default_version() {
  local file="$PYTHON_DIR/pyproject.toml"

  python_client_require_line 'version = "' "$file"
  next_patch_version "$(sed -n 's/^version = "\([0-9.]*\)".*/\1/p' "$file" | head -1)"
}

bump_python_client() {
  local version="$1"
  local project_file="$PYTHON_DIR/pyproject.toml"
  local version_file="$PYTHON_DIR/src/pidgey_client/_version.py"

  python_client_require_line 'version = "' "$project_file"
  replace_in_file "s|^version = \"[^\"]*\"|version = \"${version}\"|" "$project_file"

  python_client_require_line '__version__ = "' "$version_file"
  replace_in_file "s|^__version__ = \"[^\"]*\"|__version__ = \"${version}\"|" "$version_file"

  bump_changelog "$PYTHON_DIR/CHANGELOG.md" "$version"

  if [[ "$CHECK_ONLY" != "true" ]]; then
    echo "Bumped python-client to $version"
  fi
}
