#!/usr/bin/env bash
# Runs every check of the Python client under clients/python: the lock, format,
# lint, type and test checks, then the changelog heading of the current version,
# the build smoke check (python_smoke_test.sh), the release script tests
# (test/python_release_scripts_test.sh) and the release status script tests
# (test/python_release_status_test.sh).
# Called with no argument, from any working directory, by CI and by
# `make clients-python-checks`. It publishes nothing, needs no git checkout and
# leaves the working tree unchanged.
set -euo pipefail

SCRIPTS_DIR="$(cd "$(dirname "$0")" && pwd)"

fail() {
  echo "Python checks failed: $1" >&2
  exit 1
}

# Sets PYTHON_DIR.
# shellcheck source-path=SCRIPTDIR source=python_release_lib.sh
source "${SCRIPTS_DIR}/python_release_lib.sh"

cd "$PYTHON_DIR"

echo "==> poetry check --lock"
poetry check --lock

echo "==> poetry sync"
poetry sync

echo "==> ruff format --check"
poetry run ruff format --check

echo "==> ruff check"
poetry run ruff check

echo "==> mypy"
poetry run mypy

echo "==> coverage run -m pytest"
poetry run coverage run -m pytest

echo "==> coverage report"
poetry run coverage report

echo "==> coverage lcov"
poetry run coverage lcov -o coverage/lcov.info

echo "==> changelog heading"
version="$(project_version)"
check_changelog "$version"

echo "==> build smoke check"
"${SCRIPTS_DIR}/python_smoke_test.sh"

echo "==> release script tests"
"${SCRIPTS_DIR}/test/python_release_scripts_test.sh"

echo "==> release status script tests"
"${SCRIPTS_DIR}/test/python_release_status_test.sh"
