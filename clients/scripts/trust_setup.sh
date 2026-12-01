#!/usr/bin/env bash
# Configures npm trusted publishing (OIDC from CircleCI) for pidgey-client and
# pidgey-cli, so the publish jobs can publish with no npm token
# (release_publish.sh).
#
# Usage: trust_setup.sh   (no arguments)
#
# Run by hand by the maintainer, in a terminal, never in CI: npm 11.15.0 or later,
# logged in (npm login), with 2FA on the account. On the first 2FA page, choose to
# skip 2FA for the next 5 minutes: one approval then covers both packages.
#
# Run it only when the next release is ready: a new trusted publisher must
# complete its first publish within 2 days, so push the release tag(s) right
# after, pidgey-client first.
#
# It never replaces a configuration: a package that already has a trusted
# publisher is refused, with the `npm trust revoke` command to run by hand.
# Otherwise the publisher is created (restricted to the pidgey-npm context, with
# --allow-publish and never --allow-stage-publish) and listed. Exits non-zero if
# any package was refused or failed.
set -euo pipefail

REGISTRY="https://registry.npmjs.org/"
MIN_NPM_VERSION="11.15.0"

# CircleCI identifiers, not secrets. Organization settings (organization ID),
# Project settings > Overview (project ID) and Project Setup (pipeline definition
# ID), Organization settings > Contexts > pidgey-npm (context ID).
ORG_ID=""
PROJECT_ID=""
PIPELINE_DEFINITION_ID=""
CONTEXT_ID=""
# Must equal the oidc.circleci.com/vcs-origin claim of the CircleCI ID token: the
# repository URL without its scheme. npm does not check it when it is saved.
VCS_ORIGIN="github.com/darthjee/pidgey"
PACKAGES="pidgey-client pidgey-cli"

log() {
  echo "$1" >&2
}

fail() {
  echo "Trust setup failed: $1" >&2
  exit 1
}

usage() {
  echo "Usage: $0" >&2
  exit 1
}

check_constants() {
  local name

  for name in ORG_ID PROJECT_ID PIPELINE_DEFINITION_ID CONTEXT_ID; do
    [ -n "${!name}" ] || fail "${name} is not set in trust_setup.sh"
  done
}

check_npm_version() {
  local found major minor min_major min_minor

  found="$(npm --version)" || fail "npm --version failed"
  [[ "$found" =~ ^([0-9]+)\.([0-9]+)\.[0-9]+ ]] || fail "cannot read the npm version (\"${found}\")"
  major="${BASH_REMATCH[1]}"
  minor="${BASH_REMATCH[2]}"
  IFS=. read -r min_major min_minor _ <<< "$MIN_NPM_VERSION"

  [ "$major" -gt "$min_major" ] || { [ "$major" -eq "$min_major" ] && [ "$minor" -ge "$min_minor" ]; } \
    || fail "npm ${found} is too old: ${MIN_NPM_VERSION} or later is needed"
}

# Writes `npm trust list <pkg> --json` to ${WORK}/list.json and its messages to
# ${WORK}/list.err, and returns its exit status. Its output is not a terminal, so
# npm cannot ask for 2FA here.
list_json() {
  npm trust list "$1" --json --registry "$REGISTRY" > "${WORK}/list.json" 2> "${WORK}/list.err"
}

# Sets TRUST_IDS to the IDs of the trusted publishers of <pkg>, one per line, and
# returns 1 when they cannot be told. Never call it in a command substitution.
read_trust_ids() {
  local pkg="$1" status=0

  TRUST_IDS=""

  list_json "$pkg" || status=$?

  if [ "$status" -ne 0 ] && grep -Eq '^npm (error|ERR!) code EOTP$' "${WORK}/list.err"; then
    # That report is not shown: nothing waits for the URL it prints. The call in
    # the terminal prints the one to open.
    log "npm needs 2FA: approve it and choose to skip 2FA for the next 5 minutes"
    npm trust list "$pkg" --registry "$REGISTRY" || return 1
    status=0
    list_json "$pkg" || status=$?
  fi

  cat "${WORK}/list.err" >&2
  [ "$status" -eq 0 ] || return 1

  # npm prints nothing when there is no configuration, otherwise one JSON object
  # per configuration, one after the other. Anything else is an error: nothing may
  # be created on an answer that is not understood.
  TRUST_IDS="$(node -e '
    const text = require("fs").readFileSync(0, "utf8").trim();
    const unexpected = () => {
      console.error("Unexpected output of npm trust list:\n" + text);
      process.exit(1);
    };
    if (text) {
      let configs;
      try {
        configs = JSON.parse("[" + text.replace(/^\}\s*(?=\{)/gm, "},") + "]").flat();
      } catch {
        unexpected();
      }
      for (const config of configs) {
        if (!config || typeof config.id !== "string" || !config.id) unexpected();
        console.log(config.id);
      }
    }
  ' < "${WORK}/list.json")" || return 1
}

# Creates the trusted publisher of <pkg> unless it has one. Returns 1 when the
# package was refused or failed. It runs in a condition, where `set -e` does not
# apply: every command is checked.
setup_package() {
  local pkg="$1" id

  log "== ${pkg} =="

  if ! read_trust_ids "$pkg"; then
    log "${pkg}: cannot read its trusted publishers, nothing was created; check with npm trust list ${pkg}"
    return 1
  fi

  if [ -n "$TRUST_IDS" ]; then
    while IFS= read -r id; do
      log "${pkg} already has a trusted publisher (id ${id}); revoke it first: npm trust revoke --id ${id} ${pkg}"
    done <<< "$TRUST_IDS"
    return 1
  fi

  if ! npm trust circleci "$pkg" \
    --org-id "$ORG_ID" \
    --project-id "$PROJECT_ID" \
    --pipeline-definition-id "$PIPELINE_DEFINITION_ID" \
    --vcs-origin "$VCS_ORIGIN" \
    --context-id "$CONTEXT_ID" \
    --allow-publish \
    --yes \
    --registry "$REGISTRY"; then
    log "${pkg}: npm trust circleci failed; check with npm trust list ${pkg}"
    return 1
  fi

  if ! npm trust list "$pkg" --registry "$REGISTRY"; then
    log "${pkg}: the trusted publisher was created, but npm trust list failed; check with npm trust list ${pkg}"
    return 1
  fi
}

[ "$#" -eq 0 ] || usage

check_constants
check_npm_version

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

FAILED=""
for pkg in $PACKAGES; do
  setup_package "$pkg" || FAILED="${FAILED} ${pkg}"
done

[ -z "$FAILED" ] || fail "refused or failed:${FAILED}"

log "Trusted publishers set up: push the release tag(s) within 2 days, pidgey-client first"
