#!/usr/bin/env bash
# End-to-end check of the Python client against a running Pidgey.
# Called with no argument, from any working directory, inside the
# `clients_python` container, by CI and by `make clients-integration` (which
# starts the integration_app, mysql and mailpit-plain services first).
set -euo pipefail

PYTHON_DIR="$(cd "$(dirname "$0")/../python" && pwd)"
WAIT_SECONDS=60

export PIDGEY_INTEGRATION_URL="${PIDGEY_INTEGRATION_URL:-http://integration_app}"
export PIDGEY_INTEGRATION_MAILPIT_URL="${PIDGEY_INTEGRATION_MAILPIT_URL:-http://mailpit-plain:9025}"

# Polls a URL until it answers 200, for at most WAIT_SECONDS.
wait_for() {
  local name="$1"
  local url="$2"

  for _ in $(seq 1 "$WAIT_SECONDS"); do
    if python3 -c '
import sys
import urllib.request

try:
    with urllib.request.urlopen(sys.argv[1], timeout=2) as response:
        sys.exit(0 if response.status == 200 else 1)
except (OSError, ValueError):
    sys.exit(1)
' "$url"; then
      return 0
    fi
    sleep 1
  done

  echo "${name} did not answer 200 at ${url} within ${WAIT_SECONDS}s" >&2
  exit 1
}

wait_for "Pidgey" "${PIDGEY_INTEGRATION_URL}/health.json"
wait_for "Mailpit" "${PIDGEY_INTEGRATION_MAILPIT_URL}/api/v1/info"

cd "$PYTHON_DIR"

echo "==> poetry sync"
poetry sync

# The tests seed their own organizations and tokens, which never leave the
# test process: no seed step and no token file here.
export PIDGEY_INTEGRATION=required

echo "==> pytest tests/integration"
# Never add --showlocals: the locals hold tokens.
poetry run pytest tests/integration --timeout=60 --tb=short
