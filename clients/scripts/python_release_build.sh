#!/usr/bin/env bash
# Release gate and build of the Python client: the logic of the
# python_release_build CI job, also runnable locally, from any working directory.
# Locally, from clients/python/:
#
#   poetry sync --with release
#   poetry run ../scripts/python_release_build.sh <tag> <out_dir>
#
# Usage: python_release_build.sh <tag> <out_dir>
#   <tag>      pidgey-client-python-vX.Y.Z
#   <out_dir>  directory that receives the wheel and the sdist: missing (it is
#              created) or empty
#
# Fails unless the tag version equals the pyproject.toml version, CHANGELOG.md has
# a "## X.Y.Z" heading, both files pass `twine check --strict`, their members
# equal wheel-files.txt and sdist-files.txt and the build smoke check passes.
# Nothing is written to <out_dir> otherwise.
#
# The build is shared with python_release_publish.sh (python_release_lib.sh),
# which builds the checkout again and only publishes if the bytes are the same.
# It needs a git checkout, for the HEAD commit time.
#
# `twine` is the one on PATH (the release dependency group). The smoke check needs
# the development group, so install both (`poetry sync --with release`).
#
# Never enable shell tracing in a release script.
set -euo pipefail

fail() {
  echo "Python release build failed: $1" >&2
  exit 1
}

log() {
  echo "==> $1" >&2
}

# shellcheck source-path=SCRIPTDIR source=python_release_lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/python_release_lib.sh"

if [ "$#" -ne 2 ] || [ -z "$1" ] || [ -z "$2" ]; then
  echo "Usage: $0 <tag> <out_dir>" >&2
  exit 1
fi

TAG="$1"
OUT_DIR="$2"

if [ -e "$OUT_DIR" ]; then
  [ -d "$OUT_DIR" ] || fail "${OUT_DIR} is not a directory"
  [ -z "$(ls -A "$OUT_DIR")" ] || fail "${OUT_DIR} is not empty"
fi

log "Checking the tag, the version and the changelog"
parse_tag "$TAG"
check_version "$VERSION"
check_changelog "$VERSION"

command -v twine > /dev/null \
  || fail "twine is not on PATH: run poetry sync --with release, then this script with poetry run"

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

log "Building the wheel and the sdist of ${VERSION}"
build_dist "${WORK}/dist"

log "Checking them with twine"
twine check --strict "${WORK}/dist/${WHEEL_NAME}" "${WORK}/dist/${SDIST_NAME}" >&2 \
  || fail "twine check failed"

log "Comparing their members with the expected file lists"
check_file_lists "${WORK}/dist/${WHEEL_NAME}" "${WORK}/dist/${SDIST_NAME}"

log "Running the build smoke check"
"${CLIENTS_DIR}/scripts/python_smoke_test.sh" >&2 || fail "the build smoke check failed"

mkdir -p "$OUT_DIR"
cp "${WORK}/dist/${WHEEL_NAME}" "${WORK}/dist/${SDIST_NAME}" "${OUT_DIR}/"

log "Built ${TAG} into ${OUT_DIR}"
