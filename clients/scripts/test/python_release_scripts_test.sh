#!/usr/bin/env bash
# Tests of python_release_build.sh and python_release_publish.sh. Called by
# python_checks.sh, from any working directory, after `poetry sync`: the builds
# are real ones, so they need the development dependencies. Takes no argument.
#
# Stub executables come first on PATH and record their calls:
#   twine    always, as the release dependency group is not installed here
#   curl     publish scenarios: answers from the fixtures of the scenario
#   python3  publish scenarios: `-I -m venv` makes a fake virtualenv whose pip and
#            python only record their calls, and `-m venv` without -I fails;
#            anything else runs the real one
#   env      publish scenarios: records its arguments and runs the real one, so
#            a token put on a command line is caught
#   poetry, dirname, mktemp, cmp, sleep, rm, find
#            publish scenarios: record and run the real one
# Every recorded call also says which variables of its environment hold the token,
# so that only `twine upload` can ever have it.
#
# The HEAD commit time is read with git where git can give it. Elsewhere (the
# clients_python service has no git) the tests give the scripts one through
# PYTHON_RELEASE_SOURCE_DATE_EPOCH. git itself is never stubbed.
#
# Nothing is published and no scenario uses the network. Writes only under a
# mktemp -d directory, besides the Poetry virtualenv and cache.
#
# Prints one line per scenario (ok / FAIL) and exits non-zero on any failure.
set -euo pipefail

SCRIPTS_DIR="$(cd "$(dirname "$0")/.." && pwd)"
PYTHON_PROJECT="$(cd "${SCRIPTS_DIR}/../python" && pwd)"

SECRET="stub-pypi-token-353"

T="$(mktemp -d)"
trap 'rm -rf "$T"' EXIT

# Nothing of the caller's environment decides a result.
unset TESTPYPI_API_TOKEN PYPI_API_TOKEN CIRCLECI SOURCE_DATE_EPOCH GIT_DIR GIT_WORK_TREE
for name in $(compgen -e | grep -E '^(TWINE|PYTHON_RELEASE)_' || true); do
  unset "$name"
done

# The commit time the scripts build with.
if command -v git > /dev/null \
  && COMMIT_TIME="$(git -C "$PYTHON_PROJECT" log -1 --format=%ct 2> /dev/null)"; then
  GIT_ANSWERS=true
else
  GIT_ANSWERS=false
  COMMIT_TIME=1700000000
  export PYTHON_RELEASE_SOURCE_DATE_EPOCH="$COMMIT_TIME"
fi

VERSION="$(cd "$PYTHON_PROJECT" && poetry version --short)"
TAG="pidgey-client-python-v${VERSION}"
WHEEL="pidgey_client-${VERSION}-py3-none-any.whl"
SDIST="pidgey_client-${VERSION}.tar.gz"

# ------------------------------------------------------------------------- stubs

export STUB_DIR="${T}/stub"
export STUB_REAL_ENV STUB_REAL_PYTHON3
STUB_REAL_ENV="$(command -v env)"
STUB_REAL_PYTHON3="$(command -v python3)"

mkdir -p "${STUB_DIR}/answers" "${T}/bin-twine" "${T}/bin-publish"
printf '%s\n' "$SECRET" > "${STUB_DIR}/secret"

# record <name and arguments>: <call> TAB <variables holding the token>
cat > "${STUB_DIR}/record.sh" <<'STUB'
record() {
  local vars call="$*"
  vars="$("$STUB_REAL_ENV" | { grep -F -- "$(cat "${STUB_DIR}/secret")" || true; } \
    | cut -d= -f1 | LC_ALL=C sort | tr '\n' ' ')"
  printf '%s\tsecret_vars=%s\n' "${call//$'\n'/ }" "${vars% }" >> "${STUB_DIR}/calls"
}
STUB

# <call> TAB <token variables> TAB <TWINE_USERNAME> TAB <repository variables>
cat > "${T}/bin-twine/twine" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
source "${STUB_DIR}/record.sh"

record "twine $*"
# Completes the line just recorded with what twine reads from its environment.
printf 'user=%s\trepository=%s\n' "${TWINE_USERNAME-unset}" \
  "${TWINE_REPOSITORY_URL-}${TWINE_REPOSITORY-}" >> "${STUB_DIR}/twine-env"

case "${1:-}" in
  check) [ "${STUB_CHECK:-ok}" = ok ] || exit 1 ;;
  upload)
    if [ "${STUB_UPLOAD:-ok}" != ok ]; then
      echo "stub twine: HTTPError: 403 Forbidden" >&2
      exit 1
    fi
    ;;
  *) exit 99 ;;
esac
STUB

# Answers from answers/<n> for the n-th call, and from the last one after that:
# the first line is the status (or "error"), the rest the body.
cat > "${T}/bin-publish/curl" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
source "${STUB_DIR}/record.sh"

record "curl $*"

output=""
previous=""
for argument in "$@"; do
  [ "$previous" != -o ] || output="$argument"
  previous="$argument"
done

count=$(($(cat "${STUB_DIR}/curl-count") + 1))
echo "$count" > "${STUB_DIR}/curl-count"

answer="${STUB_DIR}/answers/${count}"
[ -f "$answer" ] || answer="${STUB_DIR}/answers/$(ls "${STUB_DIR}/answers" | sort -n | tail -n 1)"

status="$(head -n 1 "$answer")"
if [ "$status" = error ]; then
  echo "stub curl: (6) could not resolve host" >&2
  exit 6
fi
sed 1d "$answer" > "$output"
printf '%s' "$status"
STUB

cat > "${T}/bin-publish/python3" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
source "${STUB_DIR}/record.sh"

record "python3 $*"

# Without -I, a venv.py of the current directory would be run instead.
[ "${1:-} ${2:-}" != "-m venv" ] || exit 99

if [ "${1:-} ${2:-} ${3:-}" = "-I -m venv" ]; then
  mkdir -p "$4/bin"
  cp "${STUB_DIR}/venv-pip" "$4/bin/pip"
  cp "${STUB_DIR}/venv-python" "$4/bin/python"
  exit 0
fi
exec "$STUB_REAL_PYTHON3" "$@"
STUB

# Keeps a copy of the requirements file, removed with the work directory of the
# script. Fails the first STUB_PIP_FAILURES installs.
cat > "${STUB_DIR}/venv-pip" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
source "${STUB_DIR}/record.sh"

record "venv-pip $*"

previous=""
for argument in "$@"; do
  [ "$previous" != -r ] || cat "$argument" > "${STUB_DIR}/requirements"
  previous="$argument"
done

count=$(($(cat "${STUB_DIR}/pip-count") + 1))
echo "$count" > "${STUB_DIR}/pip-count"
[ "$count" -gt "${STUB_PIP_FAILURES:-0}" ] || exit 1
STUB

cat > "${STUB_DIR}/venv-python" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
source "${STUB_DIR}/record.sh"

record "venv-python $*"
[ "${STUB_IMPORT:-ok}" = ok ] || exit 1
STUB

# Records the arguments of every `env` run from PATH, one line each.
cat > "${T}/bin-publish/env" <<'STUB'
#!/bin/sh
printf 'env %s\n' "$*" >> "${STUB_DIR}/argv"
exec "$STUB_REAL_ENV" "$@"
STUB

# The other commands of the publish script: recorded, then run.
for name in poetry dirname mktemp cmp sleep rm find; do
  # shellcheck disable=SC2016
  printf '#!/usr/bin/env bash\nsource "${STUB_DIR}/record.sh"\nrecord "%s $*"\nexec %q "$@"\n' \
    "$name" "$(command -v "$name")" > "${T}/bin-publish/${name}"
done

chmod +x "${T}/bin-twine"/* "${T}/bin-publish"/* "${STUB_DIR}/venv-pip" "${STUB_DIR}/venv-python"

BUILD_PATH="${T}/bin-twine:${PATH}"
PUBLISH_PATH="${T}/bin-publish:${T}/bin-twine:${PATH}"

# ----------------------------------------------------------------------- harness

FAILURES=0
SCENARIO=""
PROBLEMS=""
STATUS=0
ANSWERS=0

# scenario <name>: starts one with a fresh stub state.
scenario() {
  SCENARIO="$1"
  PROBLEMS=""
  ANSWERS=0
  rm -f "${STUB_DIR}/answers"/*
  : > "${STUB_DIR}/calls"
  : > "${STUB_DIR}/argv"
  : > "${STUB_DIR}/twine-env"
  : > "${STUB_DIR}/requirements"
  echo 0 > "${STUB_DIR}/curl-count"
  echo 0 > "${STUB_DIR}/pip-count"
}

# run_with <path> [NAME=value ...] <command> [argument ...]
run_with() {
  local path="$1"
  shift

  STATUS=0
  env PATH="$path" PYTHON_RELEASE_WAIT_INTERVAL=0 PYTHON_RELEASE_WAIT_TIMEOUT=30 "$@" \
    > "${T}/stdout" 2> "${T}/stderr" || STATUS=$?
}

build() { run_with "$BUILD_PATH" "$@"; }
publish() { run_with "$PUBLISH_PATH" "$@"; }

# expect <what> <command> [argument ...]
expect() {
  local what="$1"
  shift
  "$@" || PROBLEMS="${PROBLEMS}    expected: ${what}"$'\n'
}

# Ends a scenario, with the checks every scenario shares.
verdict() {
  if grep -qF -- "$SECRET" "${T}/stdout" "${T}/stderr"; then
    PROBLEMS="${PROBLEMS}    expected: the token never in stdout or stderr"$'\n'
  fi
  # The arguments of the stubs and of every `env`: what a process listing shows.
  if cut -f1 "${STUB_DIR}/calls" | cat - "${STUB_DIR}/argv" | grep -qF -- "$SECRET"; then
    PROBLEMS="${PROBLEMS}    expected: the token on no command line"$'\n'
  fi
  if ! awk -F '\t' '$2 != "secret_vars=" && $1 !~ /^twine upload / { bad = 1 } END { exit bad }' \
    "${STUB_DIR}/calls"; then
    PROBLEMS="${PROBLEMS}    expected: the token in the environment of no command but twine upload"$'\n'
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
  cat "${T}/stdout" "${T}/stderr" "${STUB_DIR}/calls" "${STUB_DIR}/argv" \
    | sed -e "s/${SECRET}/<token>/g" -e 's/^/    | /'
}

succeeded() { [ "$STATUS" -eq 0 ]; }
failed() { [ "$STATUS" -ne 0 ]; }
printed() { grep -qF -- "$1" "${T}/stdout" "${T}/stderr"; }
# <prefix> is a basic regular expression, matched at the start of a call.
called() { grep -q -- "^$1" "${STUB_DIR}/calls"; }
not_called() { ! called "$1"; }
called_times() { [ "$(grep -c -- "^$1" "${STUB_DIR}/calls")" -eq "$2" ]; }
# The arguments of the only call starting with <prefix>.
call_of() { grep -- "^$1" "${STUB_DIR}/calls" | cut -f1; }
is_empty_dir() { [ -z "$(ls -A "$1" 2> /dev/null)" ]; }
holds_the_pair() {
  [ "$(cd "$1" && find . -mindepth 1 | LC_ALL=C sort)" \
    = "$(printf './%s\n' "$WHEEL" "$SDIST" | LC_ALL=C sort)" ]
}

# ------------------------------------------------------- python_release_build.sh

BUILD="${SCRIPTS_DIR}/python_release_build.sh"
DIST="${T}/dist"

# A copy of the scripts and of the two files the gates read, to alter them.
COPY="${T}/copy"
mkdir -p "${COPY}/python"
cp -R "$SCRIPTS_DIR" "${COPY}/scripts"

copy_project() {
  cp "${PYTHON_PROJECT}/pyproject.toml" "${PYTHON_PROJECT}/CHANGELOG.md" "${COPY}/python/"
}

# refused <build script> <tag> <message>: a gate fails, before any build.
refused() {
  build "$1" "$2" "${T}/refused"
  expect "failure" failed
  expect "the message \"$3\"" printed "$3"
  expect "no twine call" not_called "twine "
  expect "nothing written" is_empty_dir "${T}/refused"
}

echo "== python release scripts ==" >&2

scenario "release_build: bad tag"
refused "$BUILD" "pidgey-client-v${VERSION}" "is not pidgey-client-python-vX.Y.Z"
verdict

scenario "release_build: pre-release tag"
refused "$BUILD" "pidgey-client-python-v0.1.0rc1" "is not pidgey-client-python-vX.Y.Z"
verdict

scenario "release_build: tag and version mismatch"
refused "$BUILD" "pidgey-client-python-v99.0.0" \
  "tag version 99.0.0 differs from the pyproject.toml version ${VERSION}"
verdict

scenario "release_build: no changelog heading for the version"
copy_project
grep -v "^## ${VERSION//./\\.}" "${PYTHON_PROJECT}/CHANGELOG.md" > "${COPY}/python/CHANGELOG.md"
refused "${COPY}/scripts/python_release_build.sh" "$TAG" "has no \"## ${VERSION}\" entry"
verdict

scenario "release_build: no changelog"
copy_project
rm "${COPY}/python/CHANGELOG.md"
refused "${COPY}/scripts/python_release_build.sh" "$TAG" "CHANGELOG.md is missing"
verdict

# The reference of the publish scenarios: a real build, with twine stubbed.
scenario "release_build: happy path, with a venv.py in the current directory"
mkdir -p "${T}/planted"
echo 'raise SystemExit("the planted venv.py ran")' > "${T}/planted/venv.py"
# shellcheck disable=SC2016
build bash -c 'cd "$1" && exec "$2" "$3" "$4"' bash "${T}/planted" "$BUILD" "$TAG" "$DIST"
expect "success" succeeded
expect "the wheel and the sdist, and nothing else" holds_the_pair "$DIST"
expect "twine check --strict on both files" \
  called "twine check --strict [^ ]*/${WHEEL} [^ ]*/${SDIST}"
expect "the file lists compared" printed "Comparing their members with the expected file lists"
expect "the smoke check run" printed "Smoke test passed"
expect "both files dated with the commit time" python3 -I -c '
import sys, tarfile, time, zipfile

epoch, wheel, sdist = int(sys.argv[1]), sys.argv[2], sys.argv[3]
date = time.gmtime(epoch)
# A zip file keeps even seconds only.
expected = (*date[:5], date.tm_sec // 2 * 2)
with zipfile.ZipFile(wheel) as archive:
    assert all(item.date_time == expected for item in archive.infolist())
with tarfile.open(sdist) as archive:
    assert all(item.mtime == epoch for item in archive.getmembers())
' "$COMMIT_TIME" "${DIST}/${WHEEL}" "${DIST}/${SDIST}"
verdict

if [ "$FAILURES" -ne 0 ]; then
  echo "Python release script tests failed: no reference build for the other scenarios" >&2
  exit 1
fi

scenario "release_build: out_dir not empty"
build "$BUILD" "$TAG" "$DIST"
expect "failure" failed
expect "a clear message" printed "${DIST} is not empty"
expect "no build" not_called "twine "
verdict

scenario "release_build: twine check fails"
build STUB_CHECK=fail "$BUILD" "$TAG" "${T}/unchecked"
expect "failure" failed
expect "a clear message" printed "twine check failed"
expect "nothing written" is_empty_dir "${T}/unchecked"
verdict

# ----------------------------------------------------- python_release_publish.sh

PUBLISH="${SCRIPTS_DIR}/python_release_publish.sh"

digest() {
  python3 -I -c 'import hashlib, sys; print(hashlib.sha256(open(sys.argv[1], "rb").read()).hexdigest())' "$1"
}

WHEEL_SHA="$(digest "${DIST}/${WHEEL}")"
SDIST_SHA="$(digest "${DIST}/${SDIST}")"
OTHER_SHA="0000000000000000000000000000000000000000000000000000000000000000"

# served <filename> <sha256> [...]: the JSON the index answers with.
served() {
  local urls=""

  while [ "$#" -gt 0 ]; do
    urls="${urls:+${urls},}{\"filename\":\"$1\",\"digests\":{\"sha256\":\"$2\"}}"
    shift 2
  done

  echo "{\"info\":{},\"urls\":[${urls}]}"
}

BOTH="$(served "$WHEEL" "$WHEEL_SHA" "$SDIST" "$SDIST_SHA")"
WHEEL_ONLY="$(served "$WHEEL" "$WHEEL_SHA")"

# answer <status> [<body>]: adds the next answer of curl.
answer() {
  ANSWERS=$((ANSWERS + 1))
  printf '%s\n%s\n' "$1" "${2:-}" > "${STUB_DIR}/answers/${ANSWERS}"
}

# Uploaded once, with both files, by the token user, with the token in
# TWINE_PASSWORD only and no repository of the environment.
uploaded_to() {
  local url="$1" tab=$'\t' pattern

  pattern="^twine upload --non-interactive --skip-existing --repository-url ${url}"
  pattern="${pattern} [^ ]*/reference/${WHEEL} [^ ]*/reference/${SDIST}${tab}secret_vars=TWINE_PASSWORD\$"

  called_times "twine " 1 \
    && grep -q -- "$pattern" "${STUB_DIR}/calls" \
    && grep -qxF -- "user=__token__${tab}repository=" "${STUB_DIR}/twine-env"
}

# The index was read with exactly the JSON URL of <base>, without any curlrc.
read_from() {
  ! call_of "curl " | grep -qv -- "^curl -q -sS .* $1/pidgey-client/${VERSION}/json$"
}

TESTPYPI_UPLOAD="https://test.pypi.org/legacy/"
PYPI_UPLOAD="https://upload.pypi.org/legacy/"
TESTPYPI_JSON="https://test.pypi.org/pypi"
PYPI_JSON="https://pypi.org/pypi"

# The only requirement pip was given: the version, with the digest of the wheel.
pinned_requirement() {
  [ "$(cat "${STUB_DIR}/requirements")" = "pidgey-client==${VERSION} --hash=sha256:${WHEEL_SHA}" ]
}

# Nothing reached the index or twine.
nothing_sent() { not_called "twine " && not_called "curl " && not_called "venv-pip "; }

scenario "release_publish: usage"
for arguments in "${TAG} ${DIST}" "--index other ${TAG} ${DIST}" "--index pypi ${TAG}" "--index" \
  "--force --index pypi ${TAG} ${DIST}"; do
  # shellcheck disable=SC2086
  publish "$PUBLISH" $arguments
  expect "failure for: ${arguments}" failed
  expect "the usage for: ${arguments}" printed "Usage: "
done
expect "nothing sent" nothing_sent
verdict

for dry_run in "" --dry-run; do
  label="${dry_run:+, dry run}"

  scenario "release_publish: PYPI_API_TOKEN set for testpypi${label}"
  publish TESTPYPI_API_TOKEN="$SECRET" PYPI_API_TOKEN="$SECRET" \
    "$PUBLISH" $dry_run --index testpypi "$TAG" "$DIST"
  expect "failure" failed
  expect "the variable named" printed "PYPI_API_TOKEN is set: the testpypi publish must not have it"
  expect "nothing sent" nothing_sent
  verdict

  scenario "release_publish: TESTPYPI_API_TOKEN set for pypi${label}"
  publish TESTPYPI_API_TOKEN="$SECRET" PYPI_API_TOKEN="$SECRET" \
    "$PUBLISH" $dry_run --index pypi "$TAG" "$DIST"
  expect "failure" failed
  expect "the variable named" printed "TESTPYPI_API_TOKEN is set: the pypi publish must not have it"
  expect "nothing sent" nothing_sent
  verdict

  scenario "release_publish: the other token set but empty${label}"
  publish TESTPYPI_API_TOKEN="$SECRET" PYPI_API_TOKEN= \
    "$PUBLISH" $dry_run --index testpypi "$TAG" "$DIST"
  expect "failure" failed
  expect "the variable named" printed "PYPI_API_TOKEN is set"
  expect "nothing sent" nothing_sent
  verdict
done

scenario "release_publish: token unset or empty"
publish "$PUBLISH" --index testpypi "$TAG" "$DIST"
expect "failure when unset" failed
expect "the variable named" printed "TESTPYPI_API_TOKEN is unset or empty"
publish PYPI_API_TOKEN= "$PUBLISH" --index pypi "$TAG" "$DIST"
expect "failure when empty" failed
expect "the variable named" printed "PYPI_API_TOKEN is unset or empty"
expect "nothing sent" nothing_sent
verdict

scenario "release_publish: tag and version mismatch"
publish PYPI_API_TOKEN="$SECRET" "$PUBLISH" --index pypi "pidgey-client-python-v99.0.0" "$DIST"
expect "failure" failed
expect "the message" printed "differs from the pyproject.toml version"
expect "nothing sent" nothing_sent
verdict

scenario "release_publish: dist with an extra file"
cp -R "$DIST" "${T}/dist-extra"
: > "${T}/dist-extra/extra.txt"
publish PYPI_API_TOKEN="$SECRET" "$PUBLISH" --index pypi "$TAG" "${T}/dist-extra"
expect "failure" failed
expect "the message" printed "must hold exactly ${WHEEL} and ${SDIST}"
expect "nothing sent" nothing_sent
verdict

scenario "release_publish: dist with a missing file"
cp -R "$DIST" "${T}/dist-missing"
rm "${T}/dist-missing/${SDIST}"
publish PYPI_API_TOKEN="$SECRET" "$PUBLISH" --index pypi "$TAG" "${T}/dist-missing"
expect "failure" failed
expect "the message" printed "must hold exactly ${WHEEL} and ${SDIST}"
expect "nothing sent" nothing_sent
verdict

for altered in "$WHEEL" "$SDIST"; do
  scenario "release_publish: ${altered} differs from the checkout"
  rm -rf "${T}/dist-altered"
  cp -R "$DIST" "${T}/dist-altered"
  printf 'x' >> "${T}/dist-altered/${altered}"
  publish PYPI_API_TOKEN="$SECRET" "$PUBLISH" --index pypi "$TAG" "${T}/dist-altered"
  expect "failure" failed
  expect "the file named" printed "${altered} differs from the one built from this checkout"
  expect "nothing sent" nothing_sent
  verdict
done

scenario "release_publish: nothing served, upload and wait on testpypi"
answer 404
answer 404
answer 200 "$WHEEL_ONLY"
answer 200 "$BOTH"
# A preset variable of the script's name must not export the token, nor may a
# credential or repository of the environment reach twine.
publish TESTPYPI_API_TOKEN="$SECRET" UPLOAD_TOKEN=preset TWINE_PASSWORD=other \
  TWINE_REPOSITORY_URL=https://elsewhere.invalid/ \
  "$PUBLISH" --index testpypi "$TAG" "$DIST"
expect "success" succeeded
expect "both files uploaded to TestPyPI with the token" uploaded_to "$TESTPYPI_UPLOAD"
expect "the JSON of TestPyPI" read_from "$TESTPYPI_JSON"
expect "polled until both are served" called_times "curl " 4
expect "a clean virtualenv, in isolated mode" called "python3 -I -m venv "
expect "one install" called_times "venv-pip " 1
expect "pip with --no-deps, --require-hashes and the TestPyPI index" \
  called "venv-pip --isolated install --no-cache-dir --no-deps --only-binary=:all: --require-hashes --index-url https://test.pypi.org/simple/ -r [^ ]*/requirements.txt"
expect "the requirement pinned to the digest of the reference wheel" pinned_requirement
expect "the import" called "venv-python -I -c import pidgey_client"
expect "the published message" printed "Published pidgey-client ${VERSION} to testpypi"
verdict

scenario "release_publish: nothing served, upload and wait on pypi"
answer 404
answer 200 "$BOTH"
publish PYPI_API_TOKEN="$SECRET" "$PUBLISH" --index pypi "$TAG" "$DIST"
expect "success" succeeded
expect "both files uploaded to PyPI with the token" uploaded_to "$PYPI_UPLOAD"
expect "the JSON of PyPI" read_from "$PYPI_JSON"
expect "no virtualenv" not_called "python3 .*-m venv "
expect "no install check" not_called "venv-pip "
expect "the published message" printed "Published pidgey-client ${VERSION} to pypi"
verdict

scenario "release_publish: run with bash -x -a"
answer 404
answer 200 "$BOTH"
publish PYPI_API_TOKEN="$SECRET" bash -x -a "$PUBLISH" --index pypi "$TAG" "$DIST"
expect "success" succeeded
expect "uploaded" uploaded_to "$PYPI_UPLOAD"
verdict

for index in testpypi pypi; do
  scenario "release_publish: ${index} already serves both files"
  answer 200 "$BOTH"
  if [ "$index" = testpypi ]; then
    publish TESTPYPI_API_TOKEN="$SECRET" "$PUBLISH" --index "$index" "$TAG" "$DIST"
  else
    publish PYPI_API_TOKEN="$SECRET" "$PUBLISH" --index "$index" "$TAG" "$DIST"
  fi
  expect "success" succeeded
  expect "the nothing-to-publish message" printed "already served by ${index}: nothing to publish"
  expect "no twine call" not_called "twine "
  expect "no wait" called_times "curl " 1
  if [ "$index" = testpypi ]; then
    expect "a clean virtualenv" called "python3 -I -m venv "
    expect "one install" called_times "venv-pip " 1
    expect "the requirement pinned to the digest of the reference wheel" pinned_requirement
    expect "the import" called "venv-python -I -c import pidgey_client"
  else
    expect "no virtualenv" not_called "python3 .*-m venv "
    expect "no install check" not_called "venv-pip "
  fi
  verdict
done

scenario "release_publish: dry run on testpypi, fully served: no virtualenv"
answer 200 "$BOTH"
publish "$PUBLISH" --dry-run --index testpypi "$TAG" "$DIST"
expect "success" succeeded
expect "the nothing-to-publish message" printed "already served by testpypi: nothing to publish"
expect "no twine call" not_called "twine "
expect "no virtualenv" not_called "python3 .*-m venv "
expect "no install check" not_called "venv-pip "
verdict

scenario "release_publish: fully served on testpypi with a failing install"
answer 200 "$BOTH"
publish TESTPYPI_API_TOKEN="$SECRET" STUB_PIP_FAILURES=1000000 PYTHON_RELEASE_WAIT_TIMEOUT=1 \
  "$PUBLISH" --index testpypi "$TAG" "$DIST"
expect "failure" failed
expect "a clear message" printed "cannot install pidgey-client==${VERSION} from TestPyPI after 1 s"
expect "no twine call" not_called "twine "
expect "no wait" called_times "curl " 1
expect "no import" not_called "venv-python "
verdict

scenario "release_publish: partial upload, only the wheel served"
answer 200 "$WHEEL_ONLY"
answer 200 "$WHEEL_ONLY"
answer 200 "$BOTH"
publish PYPI_API_TOKEN="$SECRET" "$PUBLISH" --index pypi "$TAG" "$DIST"
expect "success" succeeded
expect "twine upload --skip-existing of both files" uploaded_to "$PYPI_UPLOAD"
expect "the missing file named" printed "Uploading to pypi: ${SDIST}"
expect "polled until both are served" called_times "curl " 3
verdict

# rejected <message>: the publish fails on what the index answers, without upload.
rejected() {
  publish PYPI_API_TOKEN="$SECRET" "$PUBLISH" --index pypi "$TAG" "$DIST"
  expect "failure" failed
  expect "the message \"$1\"" printed "$1"
  expect "no twine call" not_called "twine "
}

scenario "release_publish: a served digest differs"
answer 200 "$(served "$WHEEL" "$WHEEL_SHA" "$SDIST" "$OTHER_SHA")"
rejected "the index serves ${SDIST} with a digest other than the local one"
verdict

scenario "release_publish: an extra served file"
answer 200 "$(served "$WHEEL" "$WHEEL_SHA" "other.whl" "$OTHER_SHA")"
rejected "the index serves 'other.whl', which is not in the dist folder"
verdict

scenario "release_publish: unexpected status"
answer 500 "$BOTH"
rejected "answered 500"
verdict

scenario "release_publish: invalid JSON"
answer 200 "<html>"
rejected "the answer of the index is not the expected JSON"
verdict

scenario "release_publish: JSON of another shape"
answer 200 '{"urls":[{"filename":"x"}]}'
rejected "the answer of the index is not the expected JSON"
verdict

scenario "release_publish: curl fails"
answer error
rejected "cannot read ${PYPI_JSON}/pidgey-client/${VERSION}/json"
verdict

scenario "release_publish: twine upload fails"
answer 404
publish PYPI_API_TOKEN="$SECRET" STUB_UPLOAD=fail "$PUBLISH" --index pypi "$TAG" "$DIST"
expect "failure" failed
expect "the error of twine passed through" printed "403 Forbidden"
expect "the token hint" printed "check PYPI_API_TOKEN in the pidgey-pypi context"
expect "no retry" called_times "twine " 1
expect "no wait" called_times "curl " 1
verdict

scenario "release_publish: wait timeout"
answer 404
publish PYPI_API_TOKEN="$SECRET" PYTHON_RELEASE_WAIT_TIMEOUT=1 \
  "$PUBLISH" --index pypi "$TAG" "$DIST"
expect "failure" failed
expect "the timeout named" printed "after 1 s"
expect "one upload" called_times "twine " 1
verdict

scenario "release_publish: a digest differs after the upload"
answer 404
answer 200 "$(served "$WHEEL" "$OTHER_SHA")"
publish PYPI_API_TOKEN="$SECRET" "$PUBLISH" --index pypi "$TAG" "$DIST"
expect "failure" failed
expect "the message" printed "with a digest other than the local one"
expect "no further poll" called_times "curl " 2
verdict

for index in testpypi pypi; do
  scenario "release_publish: dry run on ${index}, without a token"
  answer 404
  publish "$PUBLISH" --dry-run --index "$index" "$TAG" "$DIST"
  expect "success" succeeded
  expect "what would be uploaded" printed "would upload to ${index} ${WHEEL} and ${SDIST}"
  expect "no twine call" not_called "twine "
  expect "no wait" called_times "curl " 1
  expect "no install check" not_called "venv-pip "
  verdict
done

scenario "release_publish: dry run with a token"
answer 200 "$WHEEL_ONLY"
publish TESTPYPI_API_TOKEN="$SECRET" "$PUBLISH" --dry-run --index testpypi "$TAG" "$DIST"
expect "success" succeeded
expect "the missing file only" printed "would upload to testpypi ${SDIST}"
expect "no twine call" not_called "twine "
verdict

scenario "release_publish: the install is retried"
answer 404
answer 200 "$BOTH"
publish TESTPYPI_API_TOKEN="$SECRET" STUB_PIP_FAILURES=2 \
  "$PUBLISH" --index testpypi "$TAG" "$DIST"
expect "success" succeeded
expect "three installs" called_times "venv-pip " 3
verdict

scenario "release_publish: the install keeps failing"
answer 404
answer 200 "$BOTH"
publish TESTPYPI_API_TOKEN="$SECRET" STUB_PIP_FAILURES=1000000 PYTHON_RELEASE_WAIT_TIMEOUT=1 \
  "$PUBLISH" --index testpypi "$TAG" "$DIST"
expect "failure" failed
expect "a clear message" printed "cannot install pidgey-client==${VERSION} from TestPyPI after 1 s"
expect "no import" not_called "venv-python "
verdict

scenario "release_publish: the import fails"
answer 404
answer 200 "$BOTH"
publish TESTPYPI_API_TOKEN="$SECRET" STUB_IMPORT=fail "$PUBLISH" --index testpypi "$TAG" "$DIST"
expect "failure" failed
expect "a clear message" printed "cannot import pidgey_client"
verdict

# --------------------------------------------------------------- the commit time

# A SOURCE_DATE_EPOCH of the environment changes nothing: the byte check passes.
scenario "release_publish: SOURCE_DATE_EPOCH of the environment ignored"
answer 200 "$BOTH"
publish PYPI_API_TOKEN="$SECRET" SOURCE_DATE_EPOCH=1600000000 \
  "$PUBLISH" --index pypi "$TAG" "$DIST"
expect "success" succeeded
verdict

# GIT_DIR names no repository, so that git, where there is one, gives no time.
scenario "release_publish: no commit time"
publish PYPI_API_TOKEN="$SECRET" GIT_DIR="${T}/no-repository" PYTHON_RELEASE_SOURCE_DATE_EPOCH= \
  "$PUBLISH" --index pypi "$TAG" "$DIST"
expect "failure" failed
expect "a clear message" printed "cannot read the HEAD commit time"
expect "nothing sent" nothing_sent
verdict

scenario "release_publish: a given commit time refused in CircleCI"
publish PYPI_API_TOKEN="$SECRET" GIT_DIR="${T}/no-repository" CIRCLECI=true \
  PYTHON_RELEASE_SOURCE_DATE_EPOCH="$COMMIT_TIME" "$PUBLISH" --index pypi "$TAG" "$DIST"
expect "failure" failed
expect "a clear message" printed "PYTHON_RELEASE_SOURCE_DATE_EPOCH is refused in a CircleCI job"
expect "nothing sent" nothing_sent
verdict

# Only where git answers: elsewhere the case does not exist.
if [ "$GIT_ANSWERS" = true ]; then
  scenario "release_publish: a given commit time refused when git answers"
  publish PYPI_API_TOKEN="$SECRET" PYTHON_RELEASE_SOURCE_DATE_EPOCH="$COMMIT_TIME" \
    "$PUBLISH" --index pypi "$TAG" "$DIST"
  expect "failure" failed
  expect "a clear message" printed "but git gives the HEAD commit time"
  expect "nothing sent" nothing_sent
  verdict
fi

if [ "$FAILURES" -ne 0 ]; then
  echo "Python release script tests failed: ${FAILURES} scenario(s)" >&2
  exit 1
fi

echo "Python release script tests passed" >&2
