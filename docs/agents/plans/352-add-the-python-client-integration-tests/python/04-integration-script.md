# `python_integration.sh`

Create `clients/scripts/python_integration.sh` (executable), in the style of `clients/scripts/integration.sh` and `python_checks.sh`:

- Header comment: what it does, called with no argument from any working directory inside the `clients_python` container, by CI and `make clients-integration`.
- `set -euo pipefail`. `PYTHON_DIR="$(cd "$(dirname "$0")/../python" && pwd)"`.
- `export PIDGEY_INTEGRATION_URL="${PIDGEY_INTEGRATION_URL:-http://integration_app}"` and `export PIDGEY_INTEGRATION_MAILPIT_URL="${PIDGEY_INTEGRATION_MAILPIT_URL:-http://mailpit-plain:9025}"`.
- `wait_for <name> <url>`: up to 60 tries one second apart, each `python3 -c` with `urllib.request.urlopen(url, timeout=2)` exiting 0 only on status 200. On timeout print `<name> did not answer 200 at <url> within 60s` to stderr and exit 1. Wait for `${PIDGEY_INTEGRATION_URL}/health.json` and `${PIDGEY_INTEGRATION_MAILPIT_URL}/api/v1/info`.
- `cd "$PYTHON_DIR"`, `echo "==> poetry sync"`, `poetry sync`.
- `export PIDGEY_INTEGRATION=required`.
- `echo "==> pytest tests/integration"`, `poetry run pytest tests/integration --timeout=60 --tb=short`. Never `-l`/`--showlocals`. No coverage.

No seed step and no token file: the seed is the session fixture from step 01.

Verify locally: `make clients-integration` passes. `docker compose run --rm clients_python sh -c "cd clients/python && poetry run pytest tests/integration"` (no env) skips every case. The same command with `PIDGEY_INTEGRATION=required` fails, naming `PIDGEY_INTEGRATION_URL`.

## Files to Change

- `clients/scripts/python_integration.sh` — new, executable: readiness waits, `poetry sync`, integration pytest run.
