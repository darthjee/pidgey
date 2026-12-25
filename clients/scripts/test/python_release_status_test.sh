#!/usr/bin/env bash
# Tests of python_release_status.sh. Called by python_checks.sh, from any working
# directory, after `poetry sync`: the builds are real ones, so they need the
# development dependencies. Takes no argument.
#
# Stub executables come first on PATH and record their calls:
#   git      ls-remote, `rev-parse HEAD`, status and log answer from the scenario
#            (the clients_python service has no git). Any other call, such as
#            the ones of the build backend, goes to the real git, if there is one
#   curl     answers from the fixtures of the scenario, chosen by the URL
#   twine, gh
#            always fail: the script must call neither
#   poetry, python3, dirname, mktemp, rm
#            record and run the real one; poetry can be told to fail its build
# Every recorded call also says which variables of its environment hold a token,
# and every run of the script is given the four token variables.
#
# The commit time comes from the stubbed git, so
# PYTHON_RELEASE_SOURCE_DATE_EPOCH is unset.
#
# No scenario uses the network. Writes only under a mktemp -d directory, besides
# the Poetry virtualenv and cache.
#
# Prints one line per scenario (ok / FAIL) and exits non-zero on any failure.
set -euo pipefail

SCRIPTS_DIR="$(cd "$(dirname "$0")/.." && pwd)"
PYTHON_PROJECT="$(cd "${SCRIPTS_DIR}/../python" && pwd)"
STATUS_SCRIPT="${SCRIPTS_DIR}/python_release_status.sh"

SECRET="stub-release-token-388"

T="$(mktemp -d)"
trap 'rm -rf "$T"' EXIT

# Nothing of the caller's environment decides a result.
unset TESTPYPI_API_TOKEN PYPI_API_TOKEN GH_TOKEN GITHUB_TOKEN CIRCLECI SOURCE_DATE_EPOCH \
  GIT_DIR GIT_WORK_TREE
for name in $(compgen -e | grep -E '^(TWINE|PYTHON_RELEASE)_' || true); do
  unset "$name"
done

VERSION="$(cd "$PYTHON_PROJECT" && poetry version --short)"
TAG="pidgey-client-python-v${VERSION}"
WHEEL="pidgey_client-${VERSION}-py3-none-any.whl"
SDIST="pidgey_client-${VERSION}.tar.gz"

COMMIT="1111111111111111111111111111111111111111"
TAG_OBJECT="2222222222222222222222222222222222222222"
OTHER_COMMIT="3333333333333333333333333333333333333333"

# ------------------------------------------------------------------------- stubs

export STUB_DIR="${T}/stub"
export STUB_REAL_ENV STUB_REAL_GIT
STUB_REAL_ENV="$(command -v env)"
STUB_REAL_GIT="$(command -v git || true)"

mkdir -p "${STUB_DIR}/answers" "${T}/bin"
printf '%s\n' "$SECRET" > "${STUB_DIR}/secret"

# record <name and arguments>: <call> TAB <variables holding a token>
cat > "${STUB_DIR}/record.sh" <<'STUB'
record() {
  local vars call="$*"
  vars="$("$STUB_REAL_ENV" | { grep -F -- "$(cat "${STUB_DIR}/secret")" || true; } \
    | cut -d= -f1 | LC_ALL=C sort | tr '\n' ' ')"
  printf '%s\tsecret_vars=%s\n' "${call//$'\n'/ }" "${vars% }" >> "${STUB_DIR}/calls"
}
STUB

cat > "${T}/bin/git" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
source "${STUB_DIR}/record.sh"

record "git $*"

if [ "${1:-}" = -C ]; then
  case "${*:3}" in
    "ls-remote origin "*)
      if [ "${STUB_LS_REMOTE:-ok}" != ok ]; then
        echo "stub git: could not read from remote repository" >&2
        exit 128
      fi
      cat "${STUB_DIR}/ls-remote"
      exit 0
      ;;
    "rev-parse HEAD")
      cat "${STUB_DIR}/head"
      exit 0
      ;;
    "status --porcelain -- clients/python")
      cat "${STUB_DIR}/status"
      exit 0
      ;;
    "log -1 --format=%ct")
      echo 1700000000
      exit 0
      ;;
  esac
fi

[ -n "$STUB_REAL_GIT" ] || exit 1
exec "$STUB_REAL_GIT" "$@"
STUB

# The answer of a URL is answers/<statuses|testpypi|pypi>: the first line is the
# status (or "error"), the rest the body.
cat > "${T}/bin/curl" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
source "${STUB_DIR}/record.sh"

record "curl $*"

output=""
previous=""
url=""
for argument in "$@"; do
  [ "$previous" != -o ] || output="$argument"
  previous="$argument"
  url="$argument"
done

case "$url" in
  https://api.github.com/*) answer="${STUB_DIR}/answers/statuses" ;;
  https://test.pypi.org/*) answer="${STUB_DIR}/answers/testpypi" ;;
  https://pypi.org/*) answer="${STUB_DIR}/answers/pypi" ;;
  *) exit 99 ;;
esac

status="$(head -n 1 "$answer")"
if [ "$status" = error ]; then
  echo "stub curl: (6) could not resolve host" >&2
  exit 6
fi
sed 1d "$answer" > "$output"
printf '%s' "$status"
STUB

for name in twine gh; do
  # shellcheck disable=SC2016
  printf '#!/usr/bin/env bash\nsource "${STUB_DIR}/record.sh"\nrecord "%s $*"\nexit 99\n' \
    "$name" > "${T}/bin/${name}"
done

for name in python3 dirname mktemp rm; do
  # shellcheck disable=SC2016
  printf '#!/usr/bin/env bash\nsource "${STUB_DIR}/record.sh"\nrecord "%s $*"\nexec %q "$@"\n' \
    "$name" "$(command -v "$name")" > "${T}/bin/${name}"
done

# shellcheck disable=SC2016
printf '#!/usr/bin/env bash\nsource "${STUB_DIR}/record.sh"\nrecord "poetry $*"\n%s\nexec %q "$@"\n' \
  'if [ "${1:-}" = build ] && [ "${STUB_BUILD:-ok}" != ok ]; then echo "stub poetry: build error" >&2; exit 1; fi' \
  "$(command -v poetry)" > "${T}/bin/poetry"

chmod +x "${T}/bin"/*

STUB_PATH="${T}/bin:${PATH}"

# ----------------------------------------------------------------------- harness

FAILURES=0
SCENARIO=""
PROBLEMS=""
STATUS=0

# run_with [NAME=value ...] <command> [argument ...]: with the stubs and the four
# token variables.
run_with() {
  STATUS=0
  env PATH="$STUB_PATH" TESTPYPI_API_TOKEN="$SECRET" PYPI_API_TOKEN="$SECRET" \
    GH_TOKEN="$SECRET" GITHUB_TOKEN="$SECRET" "$@" \
    > "${T}/stdout" 2> "${T}/stderr" || STATUS=$?
}

# report [NAME=value ...]: the status of TAG.
report() { run_with "$@" "$STATUS_SCRIPT" "$TAG"; }

# expect <what> <command> [argument ...]
expect() {
  local what="$1"
  shift
  "$@" || PROBLEMS="${PROBLEMS}    expected: ${what}"$'\n'
}

# Ends a scenario, with the checks every scenario shares.
verdict() {
  if grep -qF -- "$SECRET" "${T}/stdout" "${T}/stderr"; then
    PROBLEMS="${PROBLEMS}    expected: no token in stdout or stderr"$'\n'
  fi
  if cut -f1 "${STUB_DIR}/calls" | grep -qF -- "$SECRET"; then
    PROBLEMS="${PROBLEMS}    expected: a token on no command line"$'\n'
  fi
  if ! awk -F '\t' '$2 != "secret_vars=" { bad = 1 } END { exit bad }' "${STUB_DIR}/calls"; then
    PROBLEMS="${PROBLEMS}    expected: a token in the environment of no command"$'\n'
  fi
  if grep -qE '^(twine|gh) ' "${STUB_DIR}/calls"; then
    PROBLEMS="${PROBLEMS}    expected: no twine or gh call"$'\n'
  fi
  # Past the global options and their values, a subcommand that only reads.
  # `git config` can write, so only the listing of the build backend passes: it
  # makes that call in a git checkout, as in CI.
  if ! awk -F '\t' '
    $1 ~ /^git / && $1 != "git config -l" {
      count = split($1, words, " ")
      i = 2
      while (i <= count && words[i] ~ /^-/)
        i += (words[i] ~ /^(-C|-c|--git-dir|--work-tree)$/) ? 2 : 1
      if (words[i] !~ /^(ls-remote|rev-parse|log|status|ls-files|check-ignore)$/) bad = 1
    }
    END { exit bad }' "${STUB_DIR}/calls"; then
    PROBLEMS="${PROBLEMS}    expected: only reading git subcommands"$'\n'
  fi
  # Exactly this form: a GET, without a header, a body or a curlrc.
  if grep '^curl ' "${STUB_DIR}/calls" | cut -f1 \
    | grep -qvE '^curl -q -sS --max-time 30 -o [^ ]+ -w %\{http_code\} https://[^ ]+$'; then
    PROBLEMS="${PROBLEMS}    expected: only GET requests"$'\n'
  fi

  if [ -z "$PROBLEMS" ]; then
    echo "ok   ${SCENARIO}"
    return
  fi

  FAILURES=$((FAILURES + 1))
  echo "FAIL ${SCENARIO}"
  printf '%s' "$PROBLEMS"
  echo "    exit status: ${STATUS}"
  # The token is masked, also in a failure report.
  cat "${T}/stdout" "${T}/stderr" "${STUB_DIR}/calls" \
    | sed -e "s/${SECRET}/<token>/g" -e 's/^/    | /'
}

exits() { [ "$STATUS" -eq "$1" ]; }
printed() { grep -qF -- "$1" "${T}/stdout" "${T}/stderr"; }
# A whole line of the report.
line() { grep -qxF -- "$1" "${T}/stdout"; }
no_line() { ! line "$1"; }
# <prefix> is a basic regular expression, matched at the start of a call.
called() { grep -q -- "^$1" "${STUB_DIR}/calls"; }
not_called() { ! called "$1"; }
called_times() { [ "$(grep -c -- "^$1" "${STUB_DIR}/calls")" -eq "$2" ]; }

# section <title>: the lines of one section of the report.
section() { awk -v title="$1" '$0 == title { inside = 1; next } /^$/ { inside = 0 } inside' "${T}/stdout"; }
# in_section <title> <line>
in_section() { section "$1" | grep -qxF -- "$2"; }

# files <index> <wheel state> <sdist state>
files() {
  expect "$1: the wheel $2" in_section "$1" "  ${WHEEL}: $2"
  expect "$1: the sdist $3" in_section "$1" "  ${SDIST}: $3"
}

# ---------------------------------------------------------------------- fixtures

# The digests of a build of the checkout, with the stubs, as the script builds it.
DIST="${T}/dist"
mkdir -p "${T}/reference"
: > "${STUB_DIR}/calls"
# shellcheck disable=SC2016
run_with bash -c 'set -euo pipefail
fail() { echo "$1" >&2; exit 1; }
source "$1/python_release_lib.sh"
parse_tag "$2"
build_dist "$3"' bash "$SCRIPTS_DIR" "$TAG" "$DIST"
if [ "$STATUS" -ne 0 ]; then
  cat "${T}/stderr" >&2
  echo "Python release status tests failed: no reference build" >&2
  exit 1
fi

digest() {
  python3 -I -c 'import hashlib, sys; print(hashlib.sha256(open(sys.argv[1], "rb").read()).hexdigest())' "$1"
}

WHEEL_SHA="$(digest "${DIST}/${WHEEL}")"
SDIST_SHA="$(digest "${DIST}/${SDIST}")"
OTHER_SHA="0000000000000000000000000000000000000000000000000000000000000000"

# served <filename> <sha256> [...]: the JSON an index answers with.
served() {
  local urls=""

  while [ "$#" -gt 0 ]; do
    urls="${urls:+${urls},}{\"filename\":\"$1\",\"digests\":{\"sha256\":\"$2\"}}"
    shift 2
  done

  echo "{\"info\":{},\"urls\":[${urls}]}"
}

BOTH="$(served "$WHEEL" "$WHEEL_SHA" "$SDIST" "$SDIST_SHA")"

# job <name> <state>: one commit status.
job() {
  echo "{\"context\":\"ci/circleci: $1\",\"state\":\"$2\",\"target_url\":\"https://ci.invalid/$1/$2\"}"
}

# statuses <status entry> [...]
statuses() {
  local IFS=,
  echo "[$*]"
}

BUILD_OK="$(job python_release_build success)"
TESTPYPI_OK="$(job python_publish_testpypi success)"
PYPI_OK="$(job python_publish_pypi success)"
ALL_OK="$(statuses "$BUILD_OK" "$TESTPYPI_OK" "$PYPI_OK")"

# answer <statuses|testpypi|pypi> <status> [<body>]
answer() {
  printf '%s\n%s\n' "$2" "${3:-}" > "${STUB_DIR}/answers/$1"
}

# remote <sha> <ref> [...]: what ls-remote prints.
remote() {
  : > "${STUB_DIR}/ls-remote"
  while [ "$#" -gt 0 ]; do
    printf '%s\t%s\n' "$1" "$2" >> "${STUB_DIR}/ls-remote"
    shift 2
  done
}

# scenario <name>: starts one with a fresh stub state, a clean release.
scenario() {
  SCENARIO="$1"
  PROBLEMS=""
  : > "${STUB_DIR}/calls"
  : > "${STUB_DIR}/status"
  echo "$COMMIT" > "${STUB_DIR}/head"
  remote "$COMMIT" "refs/tags/${TAG}"
  answer statuses 200 "$ALL_OK"
  answer testpypi 200 "$BOTH"
  answer pypi 200 "$BOTH"
}

# ------------------------------------------------------------------- scenarios

echo "== python release status ==" >&2

scenario "status: clean release"
report
expect "exit 0" exits 0
expect "the commit" in_section Tag "  on origin, commit ${COMMIT}"
expect "the build job" in_section CI "  python_release_build: success https://ci.invalid/python_release_build/success"
expect "the TestPyPI job" in_section CI "  python_publish_testpypi: success https://ci.invalid/python_publish_testpypi/success"
expect "the PyPI job" in_section CI "  python_publish_pypi: success https://ci.invalid/python_publish_pypi/success"
files TestPyPI matches matches
files PyPI matches matches
expect "the result" line "Result: clean"
expect "the statuses of the tag commit" called \
  "curl .* https://api.github.com/repos/darthjee/pidgey/commits/${COMMIT}/statuses?per_page=100"
expect "the JSON of TestPyPI" called "curl .* https://test.pypi.org/pypi/pidgey-client/${VERSION}/json"
expect "the JSON of PyPI" called "curl .* https://pypi.org/pypi/pidgey-client/${VERSION}/json"
expect "three requests" called_times "curl " 3
expect "one build" called_times "poetry build " 1
verdict

scenario "status: run with bash -x -a"
run_with bash -x -a "$STATUS_SCRIPT" "$TAG"
expect "exit 0" exits 0
verdict

scenario "status: usage and malformed tag"
for arguments in "" "${TAG} extra" "v${VERSION}" "pidgey-client-python-v0.1.0rc1"; do
  # shellcheck disable=SC2086
  run_with "$STATUS_SCRIPT" $arguments
  expect "exit 2 for: ${arguments}" exits 2
done
expect "no request" not_called "curl "
expect "no git call" not_called "git "
verdict

scenario "status: tag absent, nothing served"
remote
answer testpypi 404
answer pypi 404
report
expect "exit 1" exits 1
expect "the tag said absent" in_section Tag "  not on origin"
expect "the CI section skipped" in_section CI "  skipped: the tag is not on origin"
files TestPyPI missing missing
files PyPI missing missing
expect "no statuses request" not_called "curl .*api.github.com"
expect "no build" not_called "poetry build "
verdict

scenario "status: tag absent, files served"
remote
report
expect "exit 2" exits 2
files TestPyPI "not checked" "not checked"
files PyPI "not checked" "not checked"
verdict

scenario "status: annotated tag"
remote "$TAG_OBJECT" "refs/tags/${TAG}" "$COMMIT" "refs/tags/${TAG}^{}"
report
expect "exit 0" exits 0
expect "the peeled commit" in_section Tag "  on origin, commit ${COMMIT}"
expect "the statuses of it" called "curl .*/commits/${COMMIT}/statuses"
verdict

scenario "status: HEAD is not the tag commit"
echo "$OTHER_COMMIT" > "${STUB_DIR}/head"
report
expect "exit 2" exits 2
expect "the reason" printed "HEAD is not the tag commit: check out ${TAG}"
files TestPyPI "not checked" "not checked"
files PyPI "not checked" "not checked"
expect "no build" not_called "poetry build "
verdict

scenario "status: HEAD is not the tag commit, nothing served"
echo "$OTHER_COMMIT" > "${STUB_DIR}/head"
answer testpypi 404
answer pypi 404
report
expect "exit 1" exits 1
verdict

scenario "status: dirty tree"
echo " M clients/python/pyproject.toml" > "${STUB_DIR}/status"
report
expect "exit 2" exits 2
expect "the reason" printed "clients/python has changes: check out ${TAG}"
files PyPI "not checked" "not checked"
expect "no build" not_called "poetry build "
verdict

scenario "status: build failure"
report STUB_BUILD=fail
expect "exit 2" exits 2
expect "the reason" line "  not checked: the local build failed: poetry build failed"
files TestPyPI "not checked" "not checked"
files PyPI "not checked" "not checked"
expect "the CI section still there" in_section CI "  python_publish_pypi: success https://ci.invalid/python_publish_pypi/success"
verdict

scenario "status: partial upload"
answer pypi 200 "$(served "$WHEEL" "$WHEEL_SHA")"
report
expect "exit 1" exits 1
files TestPyPI matches matches
files PyPI matches missing
expect "the result" line "Result: not clean"
verdict

scenario "status: digest mismatch"
answer testpypi 200 "$(served "$WHEEL" "$WHEEL_SHA" "$SDIST" "$OTHER_SHA")"
report
expect "exit 1" exits 1
files TestPyPI matches differs
files PyPI matches matches
expect "the local Poetry version" printed "Local toolchain: Poetry"
expect "the toolchain note" printed "darthjee/circleci_django:0.2.0, Poetry 2.5.1"
verdict

scenario "status: unexpected file"
answer pypi 200 "$(served "$WHEEL" "$WHEEL_SHA" "$SDIST" "$SDIST_SHA" "other.whl" "$OTHER_SHA")"
report
expect "exit 1" exits 1
files PyPI matches matches
expect "the file listed" in_section PyPI "  'other.whl': unexpected"
verdict

scenario "status: unexpected file with a newline and an escape in its name"
answer testpypi 404
answer pypi 200 "$(served 'evil\nResult: clean\u001b[2J' "$OTHER_SHA")"
report
expect "exit 1" exits 1
expect "the name escaped, on one line" in_section PyPI "  'evil\\nResult: clean\\x1b[2J': unexpected"
expect "no forged line" no_line "Result: clean"
verdict

scenario "status: failed job, the next one not reported"
answer statuses 200 "$(statuses "$BUILD_OK" "$(job python_publish_testpypi failure)")"
report
expect "exit 1" exits 1
expect "the failure" in_section CI "  python_publish_testpypi: failure https://ci.invalid/python_publish_testpypi/failure"
expect "the unreported job" in_section CI "  python_publish_pypi: not reported"
verdict

scenario "status: pending job"
answer statuses 200 "$(statuses "$BUILD_OK" "$TESTPYPI_OK" "$(job python_publish_pypi pending)")"
report
expect "exit 1" exits 1
expect "the pending job" in_section CI "  python_publish_pypi: pending https://ci.invalid/python_publish_pypi/pending"
verdict

scenario "status: re-run job, the newest status wins"
answer statuses 200 "$(statuses "$BUILD_OK" "$TESTPYPI_OK" "$PYPI_OK" \
  "$(job python_publish_pypi failure)")"
report
expect "exit 0" exits 0
answer statuses 200 "$(statuses "$BUILD_OK" "$TESTPYPI_OK" "$(job python_publish_pypi failure)" \
  "$PYPI_OK")"
report
expect "exit 1" exits 1
expect "the newest state" in_section CI "  python_publish_pypi: failure https://ci.invalid/python_publish_pypi/failure"
verdict

scenario "status: no job reported"
answer statuses 200 "[]"
report
expect "exit 1" exits 1
expect "the build job" in_section CI "  python_release_build: not reported"
verdict

for case in "500|{}|answered 500" "200|<html>|unexpected answer" \
  "200|{\"urls\":[{\"filename\":\"x\"}]}|unexpected answer" "error||cannot read"; do
  IFS='|' read -r status body reason <<< "$case"
  scenario "status: TestPyPI answers ${status} ${body}"
  answer testpypi "$status" "$body"
  report
  expect "exit 2" exits 2
  expect "TestPyPI unknown" grep -q "unknown: .*${reason}" <<< "$(section TestPyPI)"
  files PyPI matches matches
  verdict
done

for case in "403|{\"message\":\"API rate limit exceeded\"}|answered 403" \
  "200|<html>|unexpected answer" "200|{}|unexpected answer" "200|[1]|unexpected answer" \
  "error||cannot read"; do
  IFS='|' read -r status body reason <<< "$case"
  scenario "status: GitHub answers ${status} ${body}"
  answer statuses "$status" "$body"
  report
  expect "exit 2" exits 2
  expect "CI unknown" grep -q "unknown: .*${reason}" <<< "$(section CI)"
  files TestPyPI matches matches
  files PyPI matches matches
  verdict
done

scenario "status: unknown takes precedence over not clean"
answer testpypi 500
answer pypi 404
report
expect "exit 2" exits 2
verdict

scenario "status: ls-remote fails"
report STUB_LS_REMOTE=fail
expect "exit 2" exits 2
expect "the tag unknown" in_section Tag "  unknown: git ls-remote origin failed"
expect "CI unknown" in_section CI "  unknown: the tag commit is unknown"
files TestPyPI "not checked" "not checked"
files PyPI "not checked" "not checked"
expect "no build" not_called "poetry build "
verdict

if [ "$FAILURES" -ne 0 ]; then
  echo "Python release status tests failed: ${FAILURES} scenario(s)" >&2
  exit 1
fi

echo "Python release status tests passed" >&2
