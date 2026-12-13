# Plan: Add the Python client integration tests

Issue: [352-add-the-python-client-integration-tests.md](../../issues/352-add-the-python-client-integration-tests.md)

## Overview

Add end-to-end tests for the Python client in `clients/python/tests/integration/`. They cover the send, replay, `422 IDEMPOTENCY_KEY_REUSED`, `409 NO_SMTP_CONNECTION`, `401 UNAUTHORIZED` and Django `send_mail` cases against the real `integration_app` stack, with an in-memory `urllib` seed and Mailpit checks. A new `clients/scripts/python_integration.sh` runs them in the `clients_python` compose service. `make clients-integration` calls it after the Node script, inside the existing stop-on-failure guard, and the `clients_integration` CI job prepares the Python venv and Poetry cache volumes.

Specs (in-repo, no spec hub): [testing.md > Integration tests](../../specs/python-client/testing.md#integration-tests), [testing.md > Integration in CI](../../specs/python-client/testing.md#integration-in-ci), [development.md > Makefile targets and scripts](../../specs/python-client/development.md#makefile-targets-and-scripts).

## Agents involved

- [python](python.md)
- [infra](infra.md)

## Shared contracts

- **Script:** `clients/scripts/python_integration.sh`, executable (`chmod +x`), no arguments, callable from any working directory. It runs inside the `clients_python` compose service (`darthjee/django:0.2.0`, working dir `/home/app/app`, `clients/` mounted at `/home/app/app/clients`). It exits non-zero on any failure, including the readiness waits and test failures. Owned by `python`.
- **Environment:** the script defaults `PIDGEY_INTEGRATION_URL=http://integration_app` and `PIDGEY_INTEGRATION_MAILPIT_URL=http://mailpit-plain:9025` when unset, and exports `PIDGEY_INTEGRATION=required` itself. The Makefile passes no variables.
- **Volumes:** the script runs `poetry sync`, which writes `docker_volumes/clients_python_venv` (venvs) and `docker_volumes/clients_python_poetry_cache`. These are already bind-mounted by the `clients_python` service, and CI must create them writable before `make clients-integration`. Owned by `infra`.
- **Makefile invocation:** `docker compose run --rm clients_python clients/scripts/python_integration.sh`, chained with `&&` after the Node run inside the guard that stops `integration_app` on failure. Owned by `infra`.
