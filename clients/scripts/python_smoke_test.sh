#!/usr/bin/env bash
# Build smoke check of the Python client: builds the sdist and the wheel, installs
# them into clean virtualenvs and checks what a consumer would get. Nothing is
# fetched (offline, no package index). Writes only under a mktemp -d directory,
# besides the Poetry virtualenv and cache.
# Called by python_checks.sh and python_release_build.sh, from any working
# directory. Takes no argument. Needs the development dependencies installed
# (`poetry sync`), for poetry-core and to build the sdist.
#
# It needs no git checkout: nothing it builds is published, so it does not set
# SOURCE_DATE_EPOCH.
set -euo pipefail

fail() {
  echo "Smoke test failed: $1" >&2
  exit 1
}

# shellcheck source-path=SCRIPTDIR source=python_release_lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/python_release_lib.sh"

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# --isolated: no PIP_* variable or user configuration can add a source of packages.
PIP_FLAGS=(--isolated --quiet --disable-pip-version-check --no-cache-dir)

# Run in a virtualenv that holds the installed package only.
# shellcheck disable=SC2016
IMPORT_CHECK='
import sys, importlib.metadata
import pidgey_client

installed = importlib.metadata.version("pidgey-client")
expected = sys.argv[1]
if not pidgey_client.__version__ == installed == expected:
    sys.exit(f"__version__ {pidgey_client.__version__}, metadata {installed}, expected {expected}")
if "django" in sys.modules:
    sys.exit("import pidgey_client imported django")
try:
    import pidgey_client.django
except ImportError as error:
    if "pidgey-client[django]" not in str(error):
        sys.exit(f"the ImportError of pidgey_client.django has no install hint: {error}")
else:
    sys.exit("pidgey_client.django imported without Django")
'

# Argument: the wheel.
# shellcheck disable=SC2016
METADATA_CHECK='
import email.parser, re, sys, zipfile

with zipfile.ZipFile(sys.argv[1]) as archive:
    names = [n for n in archive.namelist() if re.fullmatch(r"[^/]+\.dist-info/METADATA", n)]
    if len(names) != 1:
        sys.exit(f"the wheel holds {len(names)} METADATA files")
    metadata = email.parser.BytesParser().parsebytes(archive.read(names[0]))

if "django" not in metadata.get_all("Provides-Extra", []):
    sys.exit("METADATA has no Provides-Extra: django")

# Poetry writes: django (>=5.2) ; extra == "django"
requirements = metadata.get_all("Requires-Dist", [])
normalised = [re.sub(r"[\s()]", "", line).replace(chr(39), chr(34)) for line in requirements]
for line, short in zip(requirements, normalised):
    if not re.search(r";.*extra==", short):
        sys.exit(f"METADATA has an unconditional dependency: {line}")
expected = "django>=5.2;extra==\"django\""
if normalised.count(expected) != 1:
    sys.exit(f"METADATA must require django>=5.2 for the django extra once, found: {requirements}")
'

# clean_venv <dir>: a virtualenv without the system site packages.
clean_venv() {
  python3 -I -m venv "$1" || fail "venv: cannot create $1"
}

VERSION="$(project_version)" || fail "version: cannot read the version of pyproject.toml"

echo "== python smoke test ==" >&2

echo "-- build" >&2
poetry_build "${WORK}/dist"
WHEEL="${WORK}/dist/${WHEEL_NAME}"
SDIST="${WORK}/dist/${SDIST_NAME}"

echo "-- expected file lists" >&2
check_file_lists "$WHEEL" "$SDIST"

# With its dependencies: any runtime dependency would fail this offline install.
echo "-- wheel in a clean virtualenv" >&2
clean_venv "${WORK}/wheel-venv"
"${WORK}/wheel-venv/bin/python" -I -m pip "${PIP_FLAGS[@]}" install --no-index "$WHEEL" >&2 \
  || fail "wheel install: ${WHEEL_NAME} cannot be installed offline with its dependencies"
"${WORK}/wheel-venv/bin/python" -I -c "$IMPORT_CHECK" "$VERSION" \
  || fail "wheel import: ${WHEEL_NAME}"

# A complete sdist builds the same wheel. No build isolation, which would fetch
# poetry-core from an index: the one of the development virtualenv is used.
echo "-- wheel built from the sdist" >&2
(cd "$PYTHON_DIR" && poetry run python -I -m pip "${PIP_FLAGS[@]}" wheel \
  --no-deps --no-build-isolation --no-index -w "${WORK}/from-sdist" "$SDIST" >&2) \
  || fail "sdist build: ${SDIST_NAME} cannot be built into a wheel offline"
REBUILT="${WORK}/from-sdist/${WHEEL_NAME}"
[ -f "$REBUILT" ] || fail "sdist build: ${SDIST_NAME} did not produce ${WHEEL_NAME}"

built_members="$(wheel_members "$WHEEL")" || fail "sdist members: cannot list ${WHEEL_NAME}"
rebuilt_members="$(wheel_members "$REBUILT")" \
  || fail "sdist members: cannot list the wheel built from ${SDIST_NAME}"
if [ "$built_members" != "$rebuilt_members" ]; then
  diff <(printf '%s\n' "$built_members") <(printf '%s\n' "$rebuilt_members") >&2 || true
  fail "sdist members: the wheel built from ${SDIST_NAME} has other members than ${WHEEL_NAME}"
fi

clean_venv "${WORK}/sdist-venv"
"${WORK}/sdist-venv/bin/python" -I -m pip "${PIP_FLAGS[@]}" install --no-index "$REBUILT" >&2 \
  || fail "sdist install: the wheel built from ${SDIST_NAME} cannot be installed"
"${WORK}/sdist-venv/bin/python" -I -c 'import pidgey_client' \
  || fail "sdist import: the wheel built from ${SDIST_NAME}"

echo "-- wheel metadata" >&2
python3 -I -c "$METADATA_CHECK" "$WHEEL" || fail "wheel metadata: ${WHEEL_NAME}"

echo "Smoke test passed" >&2
