#!/usr/bin/env bash
# Publishes the Python client to one index: the logic of the
# python_publish_testpypi and python_publish_pypi CI jobs, also runnable locally,
# from any working directory. Locally, from clients/python/:
#
#   poetry sync --only release
#   poetry run ../scripts/python_release_publish.sh --dry-run --index testpypi \
#     <tag> <dist_dir>
#
# Usage: python_release_publish.sh [--dry-run] --index testpypi|pypi <tag> <dist_dir>
#   <tag>       pidgey-client-python-vX.Y.Z
#   <dist_dir>  the folder written by python_release_build.sh for that tag
#
# <dist_dir> comes from a job that runs third-party code, so it is not trusted:
# nothing is decided from the content of its files.
#
# 1. --index testpypi uses TESTPYPI_API_TOKEN and --index pypi uses
#    PYPI_API_TOKEN. Fails if the other one is set, even to an empty value, dry
#    run included; outside a dry run, fails if the selected one is unset or empty.
# 2. The tag version must be the pyproject.toml one, and <dist_dir> must hold
#    exactly the wheel and the sdist of it.
# 3. The checkout is built again and must be byte-identical to <dist_dir>. It
#    needs a git checkout, for the HEAD commit time.
# 4. The files the index serves for the version are compared with these, by name
#    and sha256 (partial-upload rule): all served and equal means nothing is
#    uploaded or waited for, and a success, on TestPyPI outside a dry run only if
#    7 passes; a different digest, a served file that is not one of them or an
#    unexpected answer fails; otherwise some or all are to be uploaded.
# 5. A dry run ends here: no token is needed, nothing is uploaded or waited for.
# 6. Uploads with `twine upload --skip-existing`, then waits until the index
#    serves every file with its digest: every PYTHON_RELEASE_WAIT_INTERVAL s
#    (default 10), for at most PYTHON_RELEASE_WAIT_TIMEOUT s (default 300).
# 7. On TestPyPI only, and never in a dry run, installs the version from there
#    into a clean virtualenv and imports pidgey_client. Also when step 4 found
#    everything served, so that a rerun after a failed install or a wait timeout
#    does not pass unchecked. pip installs, with --no-deps, only the wheel with the
#    sha256 of the one compared in step 3 (--require-hashes), whatever else the
#    index holds for the version.
#
# `twine` is the one on PATH (the release dependency group, the only one needed).
#
# The token is moved, before any other command runs, into a shell variable that is
# not exported, and reaches one child process only: `twine upload`, in its
# environment, as TWINE_PASSWORD. Never enable shell tracing in a release script,
# never print the token, and never put it on a command line (such as an argument
# of `env` or of `twine`): a process listing shows the arguments of every command.
set -euo pipefail
# Also when the script is run as `bash -x` or `bash -a`.
set +x +v +a

fail() {
  echo "Python release publish failed: $1" >&2
  exit 1
}

log() {
  echo "$1" >&2
}

usage() {
  echo "Usage: $0 [--dry-run] --index testpypi|pypi <tag> <dist_dir>" >&2
  exit 1
}

# ---------------------------------------------------------- arguments and token
# Shell builtins only until the token variables are removed from the environment.

DRY_RUN=false
INDEX=""

while [ "$#" -gt 0 ]; do
  case "$1" in
    --dry-run)
      DRY_RUN=true
      shift
      ;;
    --index)
      [ "$#" -ge 2 ] || usage
      INDEX="$2"
      shift 2
      ;;
    -*) usage ;;
    *) break ;;
  esac
done

[ "$#" -eq 2 ] && [ -n "$1" ] && [ -n "$2" ] || usage

TAG="$1"
DIST_DIR="$2"

case "$INDEX" in
  testpypi)
    TOKEN_VARIABLE=TESTPYPI_API_TOKEN
    OTHER_VARIABLE=PYPI_API_TOKEN
    UPLOAD_URL="https://test.pypi.org/legacy/"
    JSON_BASE="https://test.pypi.org/pypi"
    ;;
  pypi)
    TOKEN_VARIABLE=PYPI_API_TOKEN
    OTHER_VARIABLE=TESTPYPI_API_TOKEN
    UPLOAD_URL="https://upload.pypi.org/legacy/"
    JSON_BASE="https://pypi.org/pypi"
    ;;
  *) usage ;;
esac

[ -z "${!OTHER_VARIABLE+set}" ] \
  || fail "${OTHER_VARIABLE} is set: the ${INDEX} publish must not have it"

# Unset first: a variable of the environment with this name would stay exported.
unset UPLOAD_TOKEN
UPLOAD_TOKEN=""
if [ "$DRY_RUN" = false ]; then
  UPLOAD_TOKEN="${!TOKEN_VARIABLE:-}"
  [ -n "$UPLOAD_TOKEN" ] || fail "${TOKEN_VARIABLE} is unset or empty"
fi

# Nothing from here on has a token in its environment. Also drops any credential
# or repository twine would read from the environment.
unset TESTPYPI_API_TOKEN PYPI_API_TOKEN \
  TWINE_USERNAME TWINE_PASSWORD TWINE_REPOSITORY TWINE_REPOSITORY_URL

# shellcheck source-path=SCRIPTDIR source=python_release_lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/python_release_lib.sh"

WAIT_INTERVAL="${PYTHON_RELEASE_WAIT_INTERVAL:-10}"
WAIT_TIMEOUT="${PYTHON_RELEASE_WAIT_TIMEOUT:-300}"
[[ "$WAIT_INTERVAL" =~ ^[0-9]+$ ]] || fail "PYTHON_RELEASE_WAIT_INTERVAL is not a number of seconds"
[[ "$WAIT_TIMEOUT" =~ ^[0-9]+$ ]] || fail "PYTHON_RELEASE_WAIT_TIMEOUT is not a number of seconds"

# ------------------------------------------------------------------------ index

# Arguments: the answer of the index, then the local files. Prints the names of
# the local files the index does not serve, and exits with a message when what it
# serves cannot be completed by an upload.
# shellcheck disable=SC2016
COMPARE_SERVED='
import hashlib, json, os, sys

answer, paths = sys.argv[1], sys.argv[2:]
local = {}
for path in paths:
    with open(path, "rb") as handle:
        local[os.path.basename(path)] = hashlib.sha256(handle.read()).hexdigest()

try:
    with open(answer, "rb") as handle:
        urls = json.load(handle)["urls"]
    served = [(item["filename"], item["digests"]["sha256"]) for item in urls]
    if not all(isinstance(value, str) for pair in served for value in pair):
        raise TypeError
except (ValueError, KeyError, TypeError):
    sys.exit("the answer of the index is not the expected JSON")

for name, digest in served:
    if name not in local:
        sys.exit(f"the index serves {name!r}, which is not in the dist folder")
    if digest != local[name]:
        sys.exit(f"the index serves {name} with a digest other than the local one")

names = {name for name, _ in served}
for name in local:
    if name not in names:
        print(name)
'

# Sets MISSING to the names, one per line, of the files of the version the index
# does not serve. Ends the script on anything the partial-upload rule rejects.
read_served() {
  local url="${JSON_BASE}/pidgey-client/${VERSION}/json" answer="${WORK}/answer.json" status

  rm -f "$answer"
  status="$(curl -q -sS --max-time 30 -o "$answer" -w '%{http_code}' "$url")" \
    || fail "cannot read ${url}"

  case "$status" in
    404) MISSING="${WHEEL_NAME}"$'\n'"${SDIST_NAME}" ;;
    200)
      MISSING="$(python3 -I -c "$COMPARE_SERVED" "$answer" \
        "${REFERENCE_DIR}/${WHEEL_NAME}" "${REFERENCE_DIR}/${SDIST_NAME}")" \
        || fail "cannot publish ${VERSION} to ${INDEX}, see ${url}"
      ;;
    *) fail "${url} answered ${status}" ;;
  esac
}

# Polls until the index serves every file with its digest.
wait_until_served() {
  local deadline=$((SECONDS + WAIT_TIMEOUT))

  while true; do
    read_served
    [ -n "$MISSING" ] || return 0
    [ "$SECONDS" -lt "$deadline" ] \
      || fail "${INDEX} does not serve ${MISSING//$'\n'/ and } after ${WAIT_TIMEOUT} s; re-run the job to check again"
    log "${INDEX} does not serve ${MISSING//$'\n'/ and } yet, checking again in ${WAIT_INTERVAL} s"
    sleep "$WAIT_INTERVAL"
  done
}

# Installs the version from TestPyPI, and nothing else, into a clean virtualenv.
# The install is retried within the wait bound: the simple index, which pip reads,
# can lag behind the JSON API.
check_install() {
  local venv="${WORK}/venv" requirements="${WORK}/requirements.txt" deadline digest

  # pip selects by name and version: the hash pins it to the wheel built here.
  digest="$(python3 -I -c 'import hashlib, sys; print(hashlib.sha256(open(sys.argv[1], "rb").read()).hexdigest())' \
    "${REFERENCE_DIR}/${WHEEL_NAME}")" || fail "cannot hash ${WHEEL_NAME}"
  printf 'pidgey-client==%s --hash=sha256:%s\n' "$VERSION" "$digest" > "$requirements"

  python3 -I -m venv "$venv" || fail "cannot create a virtualenv"

  deadline=$((SECONDS + WAIT_TIMEOUT))
  # --isolated: no PIP_* variable or user configuration can add another index.
  until "${venv}/bin/pip" --isolated install --no-cache-dir --no-deps --only-binary=:all: \
    --require-hashes --index-url https://test.pypi.org/simple/ -r "$requirements" >&2; do
    [ "$SECONDS" -lt "$deadline" ] \
      || fail "cannot install pidgey-client==${VERSION} from TestPyPI after ${WAIT_TIMEOUT} s"
    log "pidgey-client==${VERSION} cannot be installed yet, trying again in ${WAIT_INTERVAL} s"
    sleep "$WAIT_INTERVAL"
  done

  "${venv}/bin/python" -I -c 'import pidgey_client' \
    || fail "cannot import pidgey_client from the ${VERSION} installed from TestPyPI"
  log "Installed pidgey-client==${VERSION} from TestPyPI and imported pidgey_client"
}

# ------------------------------------------------------------------------ gates

parse_tag "$TAG"
check_version "$VERSION"
check_dist_dir "$DIST_DIR" "$VERSION"
DIST_DIR="$(cd "$DIST_DIR" && pwd)"

command -v curl > /dev/null || fail "curl is not on PATH"
[ "$DRY_RUN" = true ] || command -v twine > /dev/null \
  || fail "twine is not on PATH: run poetry sync --only release, then this script with poetry run"

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# ------------------------------------------------------------------- byte check

REFERENCE_DIR="${WORK}/reference"
build_dist "$REFERENCE_DIR"

for name in "$WHEEL_NAME" "$SDIST_NAME"; do
  cmp -s "${REFERENCE_DIR}/${name}" "${DIST_DIR}/${name}" \
    || fail "${DIST_DIR}/${name} differs from the one built from this checkout: nothing is published"
done
log "The files of ${DIST_DIR} are byte-identical to the ones built from this checkout"

# ----------------------------------------------------------------------- upload

read_served

if [ -z "$MISSING" ]; then
  unset UPLOAD_TOKEN
  log "pidgey-client ${VERSION} is already served by ${INDEX}: nothing to publish"
  # A rerun after a failed install check ends here: check it all the same.
  [ "$INDEX" != testpypi ] || [ "$DRY_RUN" = true ] || check_install
  exit 0
fi

if [ "$DRY_RUN" = true ]; then
  log "Dry run: would upload to ${INDEX} ${MISSING//$'\n'/ and }"
  log "Dry run of pidgey-client ${VERSION} finished: nothing was published"
  exit 0
fi

log "Uploading to ${INDEX}: ${MISSING//$'\n'/ and }"

# Both files, as built here: --skip-existing leaves the ones already served. The
# token is exported in a subshell, to this command only, and never put on a
# command line. No retry.
if ! (
  export TWINE_USERNAME=__token__ TWINE_PASSWORD="$UPLOAD_TOKEN"
  exec twine upload --non-interactive --skip-existing --repository-url "$UPLOAD_URL" \
    "${REFERENCE_DIR}/${WHEEL_NAME}" "${REFERENCE_DIR}/${SDIST_NAME}" >&2
); then
  fail "twine upload to ${INDEX} failed. If it reported an auth error (403), check ${TOKEN_VARIABLE} in the pidgey-${INDEX} context: valid and scoped to pidgey-client"
fi
unset UPLOAD_TOKEN

wait_until_served

[ "$INDEX" != testpypi ] || check_install

log "Published pidgey-client ${VERSION} to ${INDEX}"
