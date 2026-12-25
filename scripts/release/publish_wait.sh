#!/usr/bin/env bash
#
# The wait for the library publish of a combined client release, of
# scripts/release.sh. Meant to be SOURCED: it reads the polling constants of
# pr.sh and uses stop (checks.sh).

# The registry publish_client publishes to
NPM_REGISTRY="https://registry.npmjs.org/"

# Prints what npm has for pidgey-client at <version>. --prefer-online and the
# explicit registry keep a cache or a user setting from misleading the wait.
query_library_version() {
  npm view "pidgey-client@$1" version --prefer-online --registry "$NPM_REGISTRY" \
    </dev/null 2>/dev/null
}

# Returns when pidgey-client <version> is on npm. Stops the script, naming the
# pushed <library_tag> and the withheld <cli_tag>, when it takes too long.
wait_for_library_publish() {
  local version="$1" library_tag="$2" cli_tag="$3" published
  local deadline=$((SECONDS + POLL_TIMEOUT))

  printf 'Waiting for pidgey-client %s on npm\n' "$version"

  while true; do
    # npm fails on a missing version, or prints nothing: both keep waiting.
    if published="$(query_library_version "$version")" &&
      [[ "$published" == "$version" ]]; then
      echo "pidgey-client $version is published."
      return 0
    fi

    if [[ $SECONDS -ge $deadline ]]; then
      stop 6 "Timed out waiting for the library publish.
Pushed tag: $library_tag
Withheld tag: $cli_tag
Did not print $version: npm view pidgey-client@$version version --prefer-online --registry $NPM_REGISTRY"
    fi
    sleep "$POLL_INTERVAL"
  done
}
