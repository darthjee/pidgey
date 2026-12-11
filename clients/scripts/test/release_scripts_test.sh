#!/usr/bin/env bash
# Tests of release_publish.sh and trust_setup.sh. Called by checks.sh, from any
# working directory, after the packages are installed: it packs both with
# release_pack.sh, so it needs their node_modules (or a Yarn cache).
#
# Stub `npm` and `circleci` executables come first on PATH. They record their
# calls and answer as each scenario needs; only `npm pack` reaches the real npm.
# A stub `env` records its arguments and runs the real one, so a credential put
# on a command line (where a process listing shows it) is caught.
# Nothing is published or configured, and the scenarios use no network. Writes
# only under a mktemp -d directory and the git-ignored folders of the packages.
#
# Prints one line per scenario (ok / FAIL) and exits non-zero on any failure.
set -euo pipefail

SCRIPTS_DIR="$(cd "$(dirname "$0")/.." && pwd)"
CLIENTS_DIR="$(cd "${SCRIPTS_DIR}/.." && pwd)"

TOKEN="stub-id-token-266"
SECRET="stub-npm-token-266"
REGISTRY="https://registry.npmjs.org/"
CLAIMS='{"aud":"npm:registry.npmjs.org"}'

T="$(mktemp -d)"
trap 'rm -rf "$T"' EXIT

# Nothing of the caller's environment decides a result.
unset NPM_TOKEN NPM_ID_TOKEN ID_TOKEN

# ---------------------------------------------------------------------- tarballs

package_version() {
  node -p 'require(process.argv[1]).version' "${CLIENTS_DIR}/$1/package.json"
}

pack() {
  if ! "${SCRIPTS_DIR}/release_pack.sh" "$1" "${T}/tarballs" 2> "${T}/pack.log"; then
    cat "${T}/pack.log" >&2
    echo "Release script tests failed: cannot pack $1" >&2
    return 1
  fi
}

LIB_VERSION="$(package_version nodejs)"
CLI_VERSION="$(package_version cli)"
LIB_TAG="pidgey-client-v${LIB_VERSION}"
CLI_TAG="pidgey-cli-v${CLI_VERSION}"

echo "== release scripts ==" >&2
LIB_TGZ="$(pack "$LIB_TAG")"
CLI_TGZ="$(pack "$CLI_TAG")"

# ------------------------------------------------------------------------- stubs

export STUB_DIR="${T}/stub"
export STUB_REAL_NPM
STUB_REAL_ENV="$(command -v env)"
export STUB_REAL_ENV
STUB_REAL_NPM="$(command -v npm)"

mkdir -p "$STUB_DIR" "${T}/bin-npm" "${T}/bin-circleci" "${T}/trust"
printf '%s\n' "$TOKEN" > "${STUB_DIR}/token"
printf '%s\n' "$SECRET" > "${STUB_DIR}/secret"
# Not empty, so a publish must replace them with empty files.
echo "# userconfig of the release script tests" > "${T}/userconfig"
echo "# global config of the release script tests" > "${T}/globalconfig"

# Records: <call> TAB <variables holding the ID token> TAB <userconfig state>
# TAB <global config state> TAB <NPM_TOKEN state> TAB <variables holding the
# NPM_TOKEN value> TAB <whether the NPM_TOKEN value is in a file of the folder of
# the userconfig, for npm publish only>.
cat > "${T}/bin-npm/npm" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail

token="$(cat "${STUB_DIR}/token")"
secret="$(cat "${STUB_DIR}/secret")"
token_vars="$(env | { grep -F -- "$token" || true; } | cut -d= -f1 | LC_ALL=C sort | tr '\n' ' ')"
secret_vars="$(env | { grep -F -- "$secret" || true; } | cut -d= -f1 | LC_ALL=C sort | tr '\n' ' ')"

# The only content a token-mode userconfig may have: a reference npm expands.
# shellcheck disable=SC2016
AUTHTOKEN_REF='//registry.npmjs.org/:_authToken=${NPM_TOKEN}'

config_state() {
  if [ -z "$1" ]; then
    echo unset
  elif [ ! -f "$1" ]; then
    echo missing
  elif [ "$(cat "$1")" = "$AUTHTOKEN_REF" ] && [ "$(wc -l < "$1")" -eq 1 ]; then
    echo authtoken-ref
  elif [ -s "$1" ]; then
    echo nonempty
  else
    echo empty
  fi
}

if [ -z "${NPM_TOKEN+set}" ]; then
  npm_token=unset
elif [ -z "$NPM_TOKEN" ]; then
  npm_token=empty
elif [ "$NPM_TOKEN" = "$secret" ]; then
  npm_token=secret
else
  npm_token=other
fi

secret_on_disk=-
if [ "${1:-}" = publish ] && [ -n "${NPM_CONFIG_USERCONFIG:-}" ]; then
  if grep -rqF -- "$secret" "$(dirname "$NPM_CONFIG_USERCONFIG")"; then
    secret_on_disk=yes
  else
    secret_on_disk=no
  fi
fi

userconfig="$(config_state "${NPM_CONFIG_USERCONFIG:-}")"
globalconfig="$(config_state "${NPM_CONFIG_GLOBALCONFIG:-}")"
# npm refuses to load one file twice.
if [ -n "${NPM_CONFIG_GLOBALCONFIG:-}" ] \
  && [ "$NPM_CONFIG_GLOBALCONFIG" = "${NPM_CONFIG_USERCONFIG:-}" ]; then
  globalconfig=userconfig
fi

printf 'npm %s\ttoken_vars=%s\tuserconfig=%s\tglobalconfig=%s\tnpm_token=%s\tsecret_vars=%s\tsecret_on_disk=%s\n' \
  "$*" "${token_vars% }" "$userconfig" "$globalconfig" "$npm_token" "${secret_vars% }" \
  "$secret_on_disk" >> "${STUB_DIR}/calls"

unexpected() {
  echo "stub npm: unexpected call" >&2
  exit 99
}

case "${1:-}" in
  pack)
    exec "$STUB_REAL_NPM" "$@"
    ;;
  view)
    if grep -qxF -- "$2" "${STUB_DIR}/published"; then
      echo "${2#*@}"
    else
      echo "npm error code E404" >&2
      exit 1
    fi
    ;;
  publish)
    case " $* " in *" --dry-run "*) exit 0 ;; esac
    if [ "${STUB_PUBLISH:-ok}" != ok ]; then
      echo "npm error code ${STUB_PUBLISH_CODE:-ENEEDAUTH}" >&2
      exit 1
    fi
    # <name>-<version>.tgz: npm serves it from now on.
    name="$(basename "$2" .tgz)"
    echo "${name%-*}@${name##*-}" >> "${STUB_DIR}/published"
    ;;
  --version)
    echo "${STUB_NPM_VERSION:-11.19.1}"
    ;;
  trust)
    case "${2:-}" in
      list)
        if [ "${4:-}" != --json ]; then
          # The call npm can ask 2FA in.
          : > "${STUB_DIR}/otp-approved"
          echo "type: circleci"
          exit 0
        fi
        # required: until the call in the terminal; always: also after it, as
        # when 2FA is not skipped for 5 minutes.
        if [ "${STUB_OTP:-}" = always ] \
          || { [ "${STUB_OTP:-}" = required ] && [ ! -f "${STUB_DIR}/otp-approved" ]; }; then
          echo "npm error code EOTP" >&2
          exit 1
        fi
        if [ "${STUB_TRUST_LIST:-ok}" != ok ]; then
          echo "npm error code E401" >&2
          exit 1
        fi
        # What npm prints: nothing, or one object per configuration.
        if [ -f "${STUB_DIR}/trust-$3" ]; then
          cat "${STUB_DIR}/trust-$3"
        fi
        ;;
      circleci)
        if [ "${STUB_TRUST_CREATE:-ok}" != ok ]; then
          echo "npm error code E409" >&2
          exit 1
        fi
        ;;
      *) unexpected ;;
    esac
    ;;
  *) unexpected ;;
esac
STUB

cat > "${T}/bin-circleci/circleci" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail

printf 'circleci %s\targc=%s\n' "$*" "$#" >> "${STUB_DIR}/calls"

case "${STUB_CIRCLECI:-ok}" in
  ok) cat "${STUB_DIR}/token" ;;
  # Prints the token and still fails: it must not be shown.
  fail)
    cat "${STUB_DIR}/token"
    echo "stub circleci: cannot create a token" >&2
    exit 1
    ;;
  empty) ;;
esac
STUB

# Records the arguments of every `env` run from PATH, one line each.
cat > "${T}/bin-npm/env" <<'STUB'
#!/bin/sh
printf 'env %s\n' "$*" >> "${STUB_DIR}/argv"
exec "$STUB_REAL_ENV" "$@"
STUB

chmod +x "${T}/bin-npm/npm" "${T}/bin-npm/env" "${T}/bin-circleci/circleci"

# Prints PATH without any circleci: CircleCI jobs, and some machines, have a real
# one. A folder that holds one is replaced by links to everything else in it.
path_without_circleci() {
  local dir result="" shadow index=0
  local IFS=:

  for dir in $PATH; do
    [ -n "$dir" ] || continue
    if [ -e "${dir}/circleci" ]; then
      index=$((index + 1))
      shadow="${T}/path/${index}"
      mkdir -p "$shadow"
      ln -s "$dir"/* "$shadow/"
      rm "${shadow}/circleci"
      dir="$shadow"
    fi
    result="${result:+${result}:}${dir}"
  done

  echo "$result"
}

STUB_PATH="${T}/bin-npm:${T}/bin-circleci:${PATH}"
NO_CIRCLECI_PATH="${T}/bin-npm:$(path_without_circleci)"

# ----------------------------------------------------------------------- harness

FAILURES=0
SCENARIO=""
PROBLEMS=""
STATUS=0

# scenario <name>: starts one with a fresh stub state.
scenario() {
  SCENARIO="$1"
  PROBLEMS=""
  rm -f "${STUB_DIR}/otp-approved" "${STUB_DIR}"/trust-*
  : > "${STUB_DIR}/published"
  : > "${STUB_DIR}/calls"
  : > "${STUB_DIR}/argv"
}

# run [NAME=value ...] <command> [argument ...]: runs it with the stubs.
run() {
  STATUS=0
  env PATH="$STUB_PATH" NPM_CONFIG_USERCONFIG="${T}/userconfig" \
    NPM_CONFIG_GLOBALCONFIG="${T}/globalconfig" NPM_CONFIG_OFFLINE=true \
    NPM_CONFIG_UPDATE_NOTIFIER=false "$@" > "${T}/stdout" 2> "${T}/stderr" || STATUS=$?
}

# expect <what> <command> [argument ...]
expect() {
  local what="$1"
  shift
  "$@" || PROBLEMS="${PROBLEMS}    expected: ${what}"$'\n'
}

# Ends a scenario, with the check every scenario shares.
verdict() {
  if grep -qF -- "$TOKEN" "${T}/stdout" "${T}/stderr"; then
    PROBLEMS="${PROBLEMS}    expected: the ID token never in stdout or stderr"$'\n'
  fi
  if grep -qF -- "$SECRET" "${T}/stdout" "${T}/stderr"; then
    PROBLEMS="${PROBLEMS}    expected: the NPM_TOKEN value never in stdout or stderr"$'\n'
  fi
  # The arguments of the stubs and of every `env`: what a process listing shows.
  if cut -f1 "${STUB_DIR}/calls" | cat - "${STUB_DIR}/argv" \
    | grep -qF -e "$TOKEN" -e "$SECRET"; then
    PROBLEMS="${PROBLEMS}    expected: the ID token and the NPM_TOKEN value on no command line"$'\n'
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
    | sed -e "s/${TOKEN}/<ID token>/g" -e "s/${SECRET}/<NPM_TOKEN>/g" -e 's/^/    | /'
}

succeeded() { [ "$STATUS" -eq 0 ]; }
failed() { [ "$STATUS" -ne 0 ]; }
printed() { grep -qF -- "$1" "${T}/stdout" "${T}/stderr"; }
not_printed() { ! printed "$1"; }
printed_line() { grep -qxF -- "$1" "${T}/stderr"; }
no_calls() { [ ! -s "${STUB_DIR}/calls" ]; }
# <prefix> is a basic regular expression, matched at the start of a call.
called() { grep -q -- "^$1" "${STUB_DIR}/calls"; }
not_called() { ! called "$1"; }
called_once() { [ "$(grep -c -- "^$1" "${STUB_DIR}/calls")" -eq 1 ]; }

# The calls, in order, with the paths that change from run to run replaced.
calls() {
  cut -f1 "${STUB_DIR}/calls" \
    | sed -E -e 's# --pack-destination .*# --pack-destination <dir>#' \
      -e 's#^npm publish [^ ]*/reference/#npm publish <reference>/#'
}

calls_are() {
  diff <(printf '%s\n' "$@") <(calls) >&2
}

# Only `npm publish` has the ID token, in NPM_ID_TOKEN alone, with an empty
# userconfig and an empty global config, in two different files, and without
# NPM_TOKEN, not even an empty one.
only_publish_gets_token() {
  awk -F '\t' '
    $1 ~ /^npm publish / {
      publishes++
      if ($2 != "token_vars=NPM_ID_TOKEN") bad = 1
      if ($3 != "userconfig=empty" || $4 != "globalconfig=empty") bad = 1
      if ($5 != "npm_token=unset" || $6 != "secret_vars=") bad = 1
      next
    }
    $1 ~ /^npm / && $2 != "token_vars=" { bad = 1 }
    END { exit (bad || publishes != 1) }
  ' "${STUB_DIR}/calls"
}

# Token mode: one `npm publish`, with NPM_TOKEN (and no other variable holding
# its value), no ID token, a userconfig holding only the ${NPM_TOKEN} reference,
# an empty global config, and the value in no file next to the userconfig. The
# other npm calls are not checked: they get the caller's environment, which a
# scenario may give an NPM_ID_TOKEN.
publish_gets_npm_token() {
  awk -F '\t' '
    $1 ~ /^npm publish / {
      publishes++
      if ($2 != "token_vars=") bad = 1
      if ($3 != "userconfig=authtoken-ref" || $4 != "globalconfig=empty") bad = 1
      if ($5 != "npm_token=secret" || $6 != "secret_vars=NPM_TOKEN") bad = 1
      if ($7 != "secret_on_disk=no") bad = 1
    }
    END { exit (bad || publishes != 1) }
  ' "${STUB_DIR}/calls"
}

no_npm_call_gets_token() {
  awk -F '\t' '$1 ~ /^npm / && $2 != "token_vars=" { bad = 1 } END { exit bad }' "${STUB_DIR}/calls"
}

# ------------------------------------------------------------ release_publish.sh

PUBLISH="${SCRIPTS_DIR}/release_publish.sh"
PACK_CALL="npm pack --ignore-scripts --json --pack-destination <dir>"
OIDC_CALL="circleci run oidc get --claims ${CLAIMS}"
PUBLISH_FLAGS="--access public --ignore-scripts --registry ${REGISTRY}"

view_call() {
  echo "npm view $1 version --registry ${REGISTRY} --color=false"
}

scenario "release_publish: real publish of pidgey-client"
# An exported ID_TOKEN of the environment must not export the fetched one.
run ID_TOKEN=preset "$PUBLISH" "$LIB_TAG" "$LIB_TGZ"
expect "success" succeeded
expect "pack, published check, ID token, publish, wait, in this order" calls_are \
  "$PACK_CALL" \
  "$(view_call "pidgey-client@${LIB_VERSION}")" \
  "$OIDC_CALL" \
  "npm publish <reference>/pidgey-client-${LIB_VERSION}.tgz ${PUBLISH_FLAGS}" \
  "$(view_call "pidgey-client@${LIB_VERSION}")"
expect "the claims in one argument" grep -qF "${OIDC_CALL}"$'\t'"argc=5" "${STUB_DIR}/calls"
expect "the token for npm publish only, with empty user and global configs" only_publish_gets_token
expect "the OIDC mode logged" printed_line "Publishing with OIDC trusted publishing"
expect "the published message" printed_line "Published pidgey-client@${LIB_VERSION}"
verdict

scenario "release_publish: real publish of pidgey-cli, after the floor wait"
echo "pidgey-client@${LIB_VERSION}" > "${STUB_DIR}/published"
run NPM_TOKEN= "$PUBLISH" "$CLI_TAG" "$CLI_TGZ"
expect "success with an empty NPM_TOKEN" succeeded
expect "the ID token fetched after the published check and the floor wait" calls_are \
  "$PACK_CALL" \
  "$(view_call "pidgey-cli@${CLI_VERSION}")" \
  "$(view_call "pidgey-client@${LIB_VERSION}")" \
  "$OIDC_CALL" \
  "npm publish <reference>/pidgey-cli-${CLI_VERSION}.tgz ${PUBLISH_FLAGS}" \
  "$(view_call "pidgey-cli@${CLI_VERSION}")"
expect "the token for npm publish only, with empty user and global configs, no NPM_TOKEN" \
  only_publish_gets_token
expect "OIDC mode for an empty NPM_TOKEN" printed_line "Publishing with OIDC trusted publishing"
expect "no token mode" not_printed "Publishing with NPM_TOKEN"
verdict

scenario "release_publish: NPM_TOKEN set, real publish of pidgey-client"
# An NPM_ID_TOKEN of the environment must not reach npm publish in token mode.
run NPM_TOKEN="$SECRET" NPM_ID_TOKEN="$TOKEN" "$PUBLISH" "$LIB_TAG" "$LIB_TGZ"
expect "success" succeeded
expect "pack, published check, publish, wait, with no ID token, in this order" calls_are \
  "$PACK_CALL" \
  "$(view_call "pidgey-client@${LIB_VERSION}")" \
  "npm publish <reference>/pidgey-client-${LIB_VERSION}.tgz ${PUBLISH_FLAGS}" \
  "$(view_call "pidgey-client@${LIB_VERSION}")"
expect "NPM_TOKEN and the \${NPM_TOKEN} reference for npm publish, no ID token" \
  publish_gets_npm_token
expect "the token mode logged" printed_line "Publishing with NPM_TOKEN"
expect "no OIDC mode" not_printed "Publishing with OIDC trusted publishing"
expect "the published message" printed_line "Published pidgey-client@${LIB_VERSION}"
verdict

scenario "release_publish: NPM_TOKEN set, real publish of pidgey-cli without circleci"
echo "pidgey-client@${LIB_VERSION}" > "${STUB_DIR}/published"
run PATH="$NO_CIRCLECI_PATH" NPM_TOKEN="$SECRET" "$PUBLISH" "$CLI_TAG" "$CLI_TGZ"
expect "success without circleci" succeeded
expect "the floor wait, then the publish" calls_are \
  "$PACK_CALL" \
  "$(view_call "pidgey-cli@${CLI_VERSION}")" \
  "$(view_call "pidgey-client@${LIB_VERSION}")" \
  "npm publish <reference>/pidgey-cli-${CLI_VERSION}.tgz ${PUBLISH_FLAGS}" \
  "$(view_call "pidgey-cli@${CLI_VERSION}")"
expect "NPM_TOKEN and the \${NPM_TOKEN} reference for npm publish, no ID token" \
  publish_gets_npm_token
expect "the token mode logged" printed_line "Publishing with NPM_TOKEN"
verdict

scenario "release_publish: NPM_TOKEN set, npm publish fails"
run NPM_TOKEN="$SECRET" STUB_PUBLISH=fail STUB_PUBLISH_CODE=EOTP "$PUBLISH" "$LIB_TAG" "$LIB_TGZ"
expect "failure" failed
expect "the error of npm passed through" printed "npm error code EOTP"
expect "the token hint" printed_line \
  "Release publish failed: npm publish failed for pidgey-client@${LIB_VERSION}. If npm reported an auth error (E401/E403/EOTP/ENEEDAUTH), check NPM_TOKEN in the pidgey-npm context: valid, not expired, read-write on pidgey-client, allowed to bypass 2FA, and the package's publishing access allows tokens"
expect "no trusted publisher hint" not_printed "the OIDC exchange was rejected"
expect "no ID token fetched" not_called "circleci "
expect "no retry" called_once "npm publish "
expect "no wait for npm" called_once "npm view "
verdict

scenario "release_publish: NPM_TOKEN set, version already on npm"
echo "pidgey-client@${LIB_VERSION}" > "${STUB_DIR}/published"
run NPM_TOKEN="$SECRET" "$PUBLISH" "$LIB_TAG" "$LIB_TGZ"
expect "success" succeeded
expect "the nothing-to-publish message" printed_line \
  "pidgey-client@${LIB_VERSION} is already on npm: nothing to publish"
expect "no ID token fetched" not_called "circleci "
expect "no publish" not_called "npm publish "
verdict

scenario "release_publish: circleci missing"
run PATH="$NO_CIRCLECI_PATH" "$PUBLISH" "$LIB_TAG" "$LIB_TGZ"
expect "failure" failed
expect "a clear message" printed_line \
  "Release publish failed: circleci is not on PATH: only a CircleCI job can publish"
expect "the failure after the published check" called "npm view "
expect "no publish" not_called "npm publish "
verdict

scenario "release_publish: circleci run oidc get fails"
run STUB_CIRCLECI=fail "$PUBLISH" "$LIB_TAG" "$LIB_TGZ"
expect "failure" failed
expect "a clear message" printed_line \
  "Release publish failed: circleci run oidc get failed: no OIDC ID token"
expect "the error of circleci passed through" printed "stub circleci: cannot create a token"
expect "no publish" not_called "npm publish "
verdict

scenario "release_publish: circleci prints nothing"
run STUB_CIRCLECI=empty "$PUBLISH" "$LIB_TAG" "$LIB_TGZ"
expect "failure" failed
expect "a clear message" printed_line \
  "Release publish failed: circleci run oidc get printed nothing: no OIDC ID token"
expect "no publish" not_called "npm publish "
verdict

scenario "release_publish: npm publish fails"
run STUB_PUBLISH=fail "$PUBLISH" "$LIB_TAG" "$LIB_TGZ"
expect "failure" failed
expect "the error of npm passed through" printed "npm error code ENEEDAUTH"
expect "the trusted publisher hint" printed_line \
  "Release publish failed: npm publish failed for pidgey-client@${LIB_VERSION}. If npm reported an auth error (E401/E403/ENEEDAUTH), the OIDC exchange was rejected: check the trusted publisher of pidgey-client (organization, project, pipeline definition, pidgey-npm context) with npm trust list pidgey-client"
expect "no token hint" not_printed "check NPM_TOKEN in the pidgey-npm context"
expect "no retry" called_once "npm publish "
expect "no wait for npm" called_once "npm view "
verdict

scenario "release_publish: version already on npm"
echo "pidgey-client@${LIB_VERSION}" > "${STUB_DIR}/published"
run PATH="$NO_CIRCLECI_PATH" "$PUBLISH" "$LIB_TAG" "$LIB_TGZ"
expect "success without circleci" succeeded
expect "the nothing-to-publish message" printed_line \
  "pidgey-client@${LIB_VERSION} is already on npm: nothing to publish"
expect "no publish" not_called "npm publish "
run "$PUBLISH" "$LIB_TAG" "$LIB_TGZ"
expect "success with circleci" succeeded
expect "no ID token fetched" not_called "circleci "
verdict

scenario "release_publish: --dry-run, with NPM_TOKEN set"
run NPM_TOKEN="$SECRET" "$PUBLISH" --dry-run "$CLI_TAG" "$CLI_TGZ"
expect "success" succeeded
expect "no ID token fetched" not_called "circleci "
expect "npm publish --dry-run" called "npm publish .* --dry-run"
expect "one publish only" called_once "npm publish "
expect "no token for npm" no_npm_call_gets_token
expect "no mode logged" not_printed "Publishing with"
verdict

scenario "release_publish: --dry-run without circleci"
run PATH="$NO_CIRCLECI_PATH" "$PUBLISH" --dry-run "$LIB_TAG" "$LIB_TGZ"
expect "success" succeeded
expect "npm publish --dry-run" called "npm publish .* --dry-run"
verdict

scenario "release_publish: tarball differs from the checkout"
cp "$CLI_TGZ" "${T}/differs.tgz"
printf 'x' >> "${T}/differs.tgz"
run "$PUBLISH" "$CLI_TAG" "${T}/differs.tgz"
expect "failure" failed
expect "the difference message" printed "differs from the one packed from this checkout: nothing is published"
expect "no ID token fetched" not_called "circleci "
expect "no publish" not_called "npm publish "
verdict

# ---------------------------------------------------------------- trust_setup.sh

# The tests run a copy with their own IDs: the committed script takes no override.
TRUST="${T}/trust/trust_setup.sh"
TEST_ORG_ID="00000000-0000-4000-8000-000000000001"
TEST_PROJECT_ID="00000000-0000-4000-8000-000000000002"
TEST_PIPELINE_ID="00000000-0000-4000-8000-000000000003"
TEST_CONTEXT_ID="00000000-0000-4000-8000-000000000004"

# trust_copy [NAME]: the copy, with the constant NAME left empty.
trust_copy() {
  sed -e "s|^ORG_ID=.*|ORG_ID=\"${TEST_ORG_ID}\"|" \
    -e "s|^PROJECT_ID=.*|PROJECT_ID=\"${TEST_PROJECT_ID}\"|" \
    -e "s|^PIPELINE_DEFINITION_ID=.*|PIPELINE_DEFINITION_ID=\"${TEST_PIPELINE_ID}\"|" \
    -e "s|^CONTEXT_ID=.*|CONTEXT_ID=\"${TEST_CONTEXT_ID}\"|" \
    "${SCRIPTS_DIR}/trust_setup.sh" \
    | sed -e "s|^${1:-NONE}=.*|${1:-NONE}=\"\"|" > "$TRUST"
  chmod +x "$TRUST"
}

# has_publisher <pkg> <id> [<id> ...]: as `npm trust list --json` prints them.
has_publisher() {
  local pkg="$1" id
  shift
  for id in "$@"; do
    printf '\n{\n  "id": "%s",\n  "type": "circleci",\n  "contextIds": [\n    "%s"\n  ]\n}\n\n' \
      "$id" "$TEST_CONTEXT_ID"
  done > "${STUB_DIR}/trust-${pkg}"
}

list_json_call() { echo "npm trust list $1 --json --registry ${REGISTRY}"; }
list_call() { echo "npm trust list $1 --registry ${REGISTRY}"; }

create_call() {
  echo "npm trust circleci $1 --org-id ${TEST_ORG_ID} --project-id ${TEST_PROJECT_ID}" \
    "--pipeline-definition-id ${TEST_PIPELINE_ID} --vcs-origin github.com/darthjee/pidgey" \
    "--context-id ${TEST_CONTEXT_ID} --allow-publish --yes --registry ${REGISTRY}"
}

revoke_line() {
  echo "$1 already has a trusted publisher (id $2); revoke it first: npm trust revoke --id $2 $1"
}

for name in ORG_ID PROJECT_ID PIPELINE_DEFINITION_ID CONTEXT_ID; do
  scenario "trust_setup: ${name} empty"
  trust_copy "$name"
  run "$TRUST"
  expect "failure" failed
  expect "the constant named" printed_line "Trust setup failed: ${name} is not set in trust_setup.sh"
  expect "no npm call" no_calls
  verdict
done

trust_copy

scenario "trust_setup: arguments given"
run "$TRUST" pidgey-client
expect "failure" failed
expect "the usage" printed "Usage: "
expect "no npm call" no_calls
verdict

scenario "trust_setup: npm older than 11.15.0"
run STUB_NPM_VERSION=11.14.1 "$TRUST"
expect "failure" failed
expect "a clear message" printed_line \
  "Trust setup failed: npm 11.14.1 is too old: 11.15.0 or later is needed"
expect "no trust call" not_called "npm trust "
verdict

scenario "trust_setup: no configuration exists"
run STUB_NPM_VERSION=11.15.0 "$TRUST"
expect "success" succeeded
expect "create then list, with exactly these flags, for both packages" calls_are \
  "npm --version" \
  "$(list_json_call pidgey-client)" \
  "$(create_call pidgey-client)" \
  "$(list_call pidgey-client)" \
  "$(list_json_call pidgey-cli)" \
  "$(create_call pidgey-cli)" \
  "$(list_call pidgey-cli)"
verdict

scenario "trust_setup: a configuration exists for one package"
has_publisher pidgey-client trust-id-1
run STUB_NPM_VERSION=12.0.0 "$TRUST"
expect "failure" failed
expect "the revoke command" printed_line "$(revoke_line pidgey-client trust-id-1)"
expect "the refused package named" printed_line "Trust setup failed: refused or failed: pidgey-client"
expect "nothing created for it, the other package set up" calls_are \
  "npm --version" \
  "$(list_json_call pidgey-client)" \
  "$(list_json_call pidgey-cli)" \
  "$(create_call pidgey-cli)" \
  "$(list_call pidgey-cli)"
verdict

scenario "trust_setup: configurations exist for both packages"
has_publisher pidgey-client trust-id-1 trust-id-2
has_publisher pidgey-cli trust-id-3
run "$TRUST"
expect "failure" failed
expect "a revoke command for the first" printed_line "$(revoke_line pidgey-client trust-id-1)"
expect "a revoke command for the second" printed_line "$(revoke_line pidgey-client trust-id-2)"
expect "a revoke command for the third" printed_line "$(revoke_line pidgey-cli trust-id-3)"
expect "nothing created" not_called "npm trust circleci "
expect "nothing revoked" not_called "npm trust revoke "
verdict

scenario "trust_setup: unexpected output of npm trust list"
echo "{}" > "${STUB_DIR}/trust-pidgey-client"
echo "not JSON" > "${STUB_DIR}/trust-pidgey-cli"
run "$TRUST"
expect "failure" failed
expect "both packages named" printed_line "Trust setup failed: refused or failed: pidgey-client pidgey-cli"
expect "the unexpected output shown" printed_line "not JSON"
expect "nothing created" not_called "npm trust circleci "
verdict

scenario "trust_setup: npm trust list fails"
run STUB_TRUST_LIST=fail "$TRUST"
expect "failure" failed
expect "the error of npm passed through" printed "npm error code E401"
expect "nothing created" not_called "npm trust circleci "
verdict

scenario "trust_setup: npm trust circleci fails"
run STUB_TRUST_CREATE=fail "$TRUST"
expect "failure" failed
expect "both packages named" printed_line "Trust setup failed: refused or failed: pidgey-client pidgey-cli"
expect "both packages tried" called "npm trust circleci pidgey-cli "
verdict

scenario "trust_setup: 2FA needed to read the configurations"
run STUB_OTP=required "$TRUST"
expect "success" succeeded
expect "one npm trust list in the terminal, then the read again" calls_are \
  "npm --version" \
  "$(list_json_call pidgey-client)" \
  "$(list_call pidgey-client)" \
  "$(list_json_call pidgey-client)" \
  "$(create_call pidgey-client)" \
  "$(list_call pidgey-client)" \
  "$(list_json_call pidgey-cli)" \
  "$(create_call pidgey-cli)" \
  "$(list_call pidgey-cli)"
expect "the report of the first read not shown" not_printed "npm error code EOTP"
verdict

scenario "trust_setup: 2FA asked again after the approval"
run STUB_OTP=always "$TRUST"
expect "failure" failed
expect "the error of npm passed through" printed_line "npm error code EOTP"
expect "both packages named" printed_line "Trust setup failed: refused or failed: pidgey-client pidgey-cli"
expect "nothing created" not_called "npm trust circleci "
verdict

if [ "$FAILURES" -ne 0 ]; then
  echo "Release script tests failed: ${FAILURES} scenario(s)" >&2
  exit 1
fi

echo "Release script tests passed" >&2
