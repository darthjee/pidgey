#!/usr/bin/env bash
# Reports the state of a release attempt of the Python client. It only reads:
# nothing is retried, uploaded, fixed, fetched or checked out. Run it from a
# checkout, from any working directory. For the digests, from clients/python/ at
# the tag:
#
#   poetry run ../scripts/python_release_status.sh <tag>
#
# Usage: python_release_status.sh <tag>
#   <tag>  pidgey-client-python-vX.Y.Z
#
# The report, on stdout:
#
# 1. Tag: whether <tag> is on origin, and on which commit (git ls-remote, an
#    annotated tag peeled).
# 2. CI: the newest state and URL of python_release_build,
#    python_publish_testpypi and python_publish_pypi, from the commit statuses of
#    the tag commit in the public GitHub API, or "not reported". Skipped when the
#    tag is not on origin.
# 3. TestPyPI and PyPI: for the wheel and the sdist, matches, differs, missing or
#    not checked; a served file that is neither of the two is unexpected.
#
# The digests are compared with a local build (build_dist of
# python_release_lib.sh, as python_release_publish.sh does), made only when HEAD
# is the tag commit and clients/python has no change. It needs Poetry, not twine.
# A toolchain other than the one of the CI image can change the bytes.
#
# A section that cannot be read says "unknown" and the others are still reported.
#
# Exit codes:
#   0  clean: the tag is on origin, the three jobs succeeded and both indexes
#      serve both files with matching digests
#   1  the report is complete and the state is not clean
#   2  usage error, or something could not be determined, a served file whose
#      digest is not checked included. Takes precedence over 1.
#
# No token is read: the ones of the environment are removed before anything else
# runs, and every request is unauthenticated (git ls-remote uses whatever access
# the remote is configured with). Never enable shell tracing in a release script.
set -euo pipefail
# Also when the script is run as `bash -x` or `bash -a`.
set +x +v +a

unset TESTPYPI_API_TOKEN PYPI_API_TOKEN GH_TOKEN GITHUB_TOKEN

# Keeps `git status` from writing the index of the repository.
export GIT_OPTIONAL_LOCKS=0

FAIL_PREFIX="Python release status failed: "

fail() {
  echo "${FAIL_PREFIX}$1" >&2
  exit 2
}

usage() {
  echo "Usage: $0 <tag>" >&2
  exit 2
}

[ "$#" -eq 1 ] && [ -n "$1" ] || usage

TAG="$1"

# shellcheck source-path=SCRIPTDIR source=python_release_lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/python_release_lib.sh"

parse_tag "$TAG"
dist_names "$VERSION"

REPO_ROOT="$(cd "${CLIENTS_DIR}/.." && pwd)"
STATUSES_BASE="https://api.github.com/repos/darthjee/pidgey/commits"
TOOLCHAIN_NOTE="a toolchain other than the one of the CI image (darthjee/circleci_django:0.2.0, Poetry 2.5.1) can change the bytes"

NOT_CLEAN=false
UNDETERMINED=false
DIFFERS=false

WORK="$(mktemp -d)" || fail "cannot create a temporary directory"
trap 'rm -rf "$WORK"' EXIT

# unknown <reason>: the current section could not be read.
unknown() {
  echo "  unknown: $1"
  UNDETERMINED=true
}

# http_get <url> <answer>: sets HTTP_STATUS. Fails when there is no answer.
http_get() {
  rm -f "$2"
  HTTP_STATUS="$(curl -q -sS --max-time 30 -o "$2" -w '%{http_code}' "$1")"
}

# -------------------------------------------------------------------------- tag

# Sets TAG_STATE (present, absent or unknown) and TAG_COMMIT.
read_tag() {
  local ref="refs/tags/${TAG}" refs sha name direct="" peeled=""

  TAG_STATE=unknown
  TAG_COMMIT=""

  if ! refs="$(git -C "$REPO_ROOT" ls-remote origin "$ref" "${ref}^{}")"; then
    unknown "git ls-remote origin failed"
    return 0
  fi

  while IFS=$'\t' read -r sha name; do
    case "$name" in
      "$ref") direct="$sha" ;;
      "${ref}^{}") peeled="$sha" ;;
    esac
  done <<< "$refs"

  TAG_COMMIT="${peeled:-$direct}"

  if [ -z "$TAG_COMMIT" ]; then
    TAG_STATE=absent
    NOT_CLEAN=true
    echo "  not on origin"
  elif [[ "$TAG_COMMIT" =~ ^[0-9a-f]{40,64}$ ]]; then
    TAG_STATE=present
    echo "  on origin, commit ${TAG_COMMIT}"
  else
    TAG_COMMIT=""
    unknown "unexpected answer of git ls-remote origin"
  fi
}

# --------------------------------------------------------------------------- CI

# Prints one line per release job from the answer of the statuses API. Exits 0
# when all succeeded, 3 when not, anything else on an unexpected answer.
# shellcheck disable=SC2016
REPORT_STATUSES='
import json, sys

sys.stdout.reconfigure(errors="backslashreplace")

def printable(value):
    return "".join(char for char in value if char.isprintable())

latest = {}
try:
    with open(sys.argv[1], "rb") as handle:
        statuses = json.load(handle)
    if not isinstance(statuses, list):
        raise TypeError
    # Newest first: the first entry of a context is the current one.
    for status in statuses:
        context, state, url = status["context"], status["state"], status.get("target_url")
        url = "" if url is None else url
        if not all(isinstance(value, str) for value in (context, state, url)):
            raise TypeError
        latest.setdefault(context, (printable(state), printable(url)))
except (ValueError, KeyError, TypeError, AttributeError):
    sys.exit(1)

clean = True
for job in ("python_release_build", "python_publish_testpypi", "python_publish_pypi"):
    state, url = latest.get("ci/circleci: " + job, ("not reported", ""))
    clean = clean and state == "success"
    print(f"  {job}: {state} {url}".rstrip())

sys.exit(0 if clean else 3)
'

read_statuses() {
  local url="${STATUSES_BASE}/${TAG_COMMIT}/statuses?per_page=100" answer="${WORK}/statuses.json"
  local report code=0

  if ! http_get "$url" "$answer"; then
    unknown "cannot read ${url}"
    return 0
  fi
  if [ "$HTTP_STATUS" != 200 ]; then
    unknown "${url} answered ${HTTP_STATUS} (403 or 429 can be the rate limit)"
    return 0
  fi

  report="$(python3 -I -c "$REPORT_STATUSES" "$answer")" || code=$?

  case "$code" in
    0) echo "$report" ;;
    3)
      echo "$report"
      NOT_CLEAN=true
      ;;
    *) unknown "unexpected answer of ${url}" ;;
  esac
}

# ------------------------------------------------------------------ local build

# Sets REFERENCE_DIR to a local build of the tag, or leaves it empty and sets
# NOT_CHECKED_REASON.
build_reference() {
  local head changes reason code log="${WORK}/build.log"

  REFERENCE_DIR=""

  case "$TAG_STATE" in
    absent)
      NOT_CHECKED_REASON="the tag is not on origin"
      return 0
      ;;
    unknown)
      NOT_CHECKED_REASON="the tag commit is unknown"
      return 0
      ;;
  esac

  if ! head="$(git -C "$REPO_ROOT" rev-parse HEAD)"; then
    NOT_CHECKED_REASON="cannot read HEAD"
    return 0
  fi
  if [ "$head" != "$TAG_COMMIT" ]; then
    NOT_CHECKED_REASON="HEAD is not the tag commit: check out ${TAG} and run again"
    return 0
  fi
  if ! changes="$(git -C "$REPO_ROOT" status --porcelain -- clients/python)"; then
    NOT_CHECKED_REASON="cannot read the state of clients/python"
    return 0
  fi
  if [ -n "$changes" ]; then
    NOT_CHECKED_REASON="clients/python has changes: check out ${TAG} with a clean clients/python and run again"
    return 0
  fi
  if ! command -v poetry > /dev/null; then
    NOT_CHECKED_REASON="poetry is not on PATH"
    return 0
  fi

  # In a subshell, so that a fail() of the build does not end the report. Not as
  # the condition of an `if`, where `set -e` would be ignored.
  set +e
  (
    set -e
    build_dist "${WORK}/reference"
  ) > "$log" 2>&1
  code=$?
  set -e

  if [ "$code" -ne 0 ]; then
    cat "$log" >&2
    reason="$(sed -n "s/^${FAIL_PREFIX}//p" "$log" | tail -n 1)"
    NOT_CHECKED_REASON="the local build failed: ${reason:-see the messages above}"
    return 0
  fi

  REFERENCE_DIR="${WORK}/reference"
}

# ---------------------------------------------------------------------- indexes

# report_index <json base>
report_index() {
  local url="$1/pidgey-client/${VERSION}/json" answer="${WORK}/answer.json"
  local states state name

  if ! http_get "$url" "$answer"; then
    unknown "cannot read ${url}"
    return 0
  fi

  case "$HTTP_STATUS" in
    404) states="missing"$'\t'"${WHEEL_NAME}"$'\n'"missing"$'\t'"${SDIST_NAME}" ;;
    200)
      if ! states="$(compare_served "$answer" "$REFERENCE_DIR")"; then
        unknown "unexpected answer of ${url}"
        return 0
      fi
      ;;
    *)
      unknown "${url} answered ${HTTP_STATUS}"
      return 0
      ;;
  esac

  while IFS=$'\t' read -r state name; do
    echo "  ${name}: ${state}"
    case "$state" in
      matches) ;;
      "not checked") UNDETERMINED=true ;;
      differs)
        DIFFERS=true
        NOT_CLEAN=true
        ;;
      *) NOT_CLEAN=true ;;
    esac
  done <<< "$states"
}

# ----------------------------------------------------------------------- report

echo "Release status of ${TAG}"

echo
echo "Tag"
read_tag

echo
echo "CI"
case "$TAG_STATE" in
  present) read_statuses ;;
  absent) echo "  skipped: the tag is not on origin" ;;
  *) unknown "the tag commit is unknown" ;;
esac

build_reference

echo
echo "Digests"
if [ -n "$REFERENCE_DIR" ]; then
  echo "  compared with a local build of the tag"
else
  echo "  not checked: ${NOT_CHECKED_REASON}"
fi

echo
echo "TestPyPI"
report_index "https://test.pypi.org/pypi"

echo
echo "PyPI"
report_index "https://pypi.org/pypi"

if [ "$DIFFERS" = true ]; then
  echo
  echo "A digest differs. Local toolchain: $(poetry --version 2> /dev/null || echo "unknown Poetry version")"
  echo "Note: ${TOOLCHAIN_NOTE}."
fi

echo
if [ "$UNDETERMINED" = true ]; then
  echo "Result: undetermined"
  exit 2
fi
if [ "$NOT_CLEAN" = true ]; then
  echo "Result: not clean"
  exit 1
fi
echo "Result: clean"
