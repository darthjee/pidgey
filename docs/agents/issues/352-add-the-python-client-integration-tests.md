# Issue: Add the Python client integration tests

## Description

Row 7 of the Python client breakdown (epic #271, decided in #285): integration tests.

- Owner: `python` (tests and script) with `infra` (Makefile and CI wiring).
- Depends on: #349 and #350 (and #351 for the Django case).
- Specs: [testing.md > Integration tests](docs/agents/specs/python-client/testing.md#integration-tests), [testing.md > Integration in CI](docs/agents/specs/python-client/testing.md#integration-in-ci), [development.md > Makefile targets and scripts](docs/agents/specs/python-client/development.md#makefile-targets-and-scripts).

### Scope

**In scope:** the integration tests and their `conftest.py` (gating, seed, Mailpit helper), `python_integration.sh`, the `Makefile` change to `clients-integration`, the CI volume preparation.

**Already done (no change needed):** `clients_integration` already declares `requires: [clients_checks, clients_python_checks]` (`.circleci/config.yml`).

**Out of scope:**

- `409 IDEMPOTENCY_KEY_IN_USE`: it needs a send still in flight. Node leaves it out too.
- Coverage: integration tests never count for coverage and are not run by `python_checks.sh`.
- Any change to the Node clients, to `integration.sh`, `integration_seed.mjs` or `integration_support.mjs`.

## Problem

The Python client (#349, #350, #351) has unit tests only. Nothing yet proves that the idempotency replay, the error envelope and the Django backend work against a real Pidgey. That proof is the epic's goal for Majora, the first consumer.

## Expected Behavior

- `clients/python/tests/integration/` with the spec's full case list, run against the real `integration_app` stack:
  - a successful send, asserted through Mailpit's HTTP API (exactly one message with a per-run unique subject);
  - the same `Idempotency-Key` and body replayed (`replayed` true, still exactly one message);
  - the same key with another body (`422 IDEMPOTENCY_KEY_REUSED`);
  - an organization without an SMTP connection (`409 NO_SMTP_CONNECTION`, `possibly_sent=False`);
  - a revoked token (`401 UNAUTHORIZED`);
  - Django: one `send_mail` through `pidgey_client.django.EmailBackend` reaches Mailpit.
- `clients/scripts/python_integration.sh`, run by `make clients-integration` in the `clients_python` service, after the Node script, against the same stack. No new Makefile target and no new CI job.
- CI: `docker_volumes/clients_python_venv` and `docker_volumes/clients_python_poetry_cache` added to the `clients_integration` job's "Prepare bind-mounted volumes" step (`mkdir -p` and `chmod -R a+rwX`).

## Solution

### Implementation details

#### `python_integration.sh`

- Same shape as `integration.sh`: `set -euo pipefail`, callable from any working directory, defaults `PIDGEY_INTEGRATION_URL=http://integration_app` and `PIDGEY_INTEGRATION_MAILPIT_URL=http://mailpit-plain:9025`.
- Waits for `${PIDGEY_INTEGRATION_URL}/health.json` and `${PIDGEY_INTEGRATION_MAILPIT_URL}/api/v1/info` to answer `200` (at most 60 s, polled with `python3 -c` and `urllib`). In the Makefile flow the Node run has already waited, so this costs nothing there. It keeps the script correct when run alone.
- `cd clients/python`, `poetry sync` (the CI job starts with empty venv and cache volumes), then `export PIDGEY_INTEGRATION=required` and `poetry run pytest tests/integration --timeout=60 --tb=short`.
- No seed step in the script. The seed is the session fixture (see Security).

#### `Makefile`

Both runs go inside the same failure guard, so `integration_app` is stopped whatever the outcome:

```make
clients-integration:
	docker compose up -d mysql mailpit-plain
	docker compose run --rm integration_app sh -c "composer install --no-interaction --no-progress && composer db:prepare"
	docker compose up -d integration_app
	{ docker compose run --rm clients clients/scripts/integration.sh \
	  && docker compose run --rm clients_python clients/scripts/python_integration.sh; } \
	  || { docker compose stop integration_app; exit 1; }
	docker compose stop integration_app
```

The `clients_python` service is on the default compose network, so `integration_app` and `mailpit-plain` resolve from it as they do from `clients`.

### Django case setup

- `tests/integration/django/conftest.py` mirrors the unit one: `settings.configure(EMAIL_BACKEND="pidgey_client.django.EmailBackend")` and `django.setup()` when not configured yet.
- The test sets the seeded values with `django.test.override_settings(PIDGEY_BASE_URL=<url>, PIDGEY_TOKEN=<token>, PIDGEY_ALLOW_INSECURE_HTTP=True)`, so the token comes from the session fixture's memory, never a file or environment variable.
- It calls `django.core.mail.send_mail` with a unique subject and asserts one Mailpit message through the shared helper.
- It runs on the service's Python 3.12, and so on Django 6.1 (the house version). The 5.2 floor is covered by the unit matrix only.

### Edge cases

- **Shared Mailpit inbox:** the Node run sends to the same `mailpit-plain` first. Every Python case builds its own subject (`pidgey-python <case> <uuid4>`). The Mailpit helper filters on the exact subject, polls for up to 10 s and asserts exactly one match. This is a port of `findMessages`/`waitForMessage` from `integration_support.mjs`.
- **Reruns:** the seed creates fresh organizations and tokens every session, so reruns against a stack that was not reset never collide.
- **Replay counting:** the replay case asserts the message count after the replay is still one, after the same wait as the first send.
- **Readiness when run alone:** handled by the script's own waits (above).
- **Failure in the Node run:** the Python run is skipped (`&&`) and the stack is stopped. The job fails on the Node failure.

### Testing strategy

- **Gating** (`tests/integration/conftest.py`, same contract as `integration_support.mjs`): with `PIDGEY_INTEGRATION_URL` unset and `PIDGEY_INTEGRATION` not `required`, every case is skipped. With `PIDGEY_INTEGRATION=required`, a missing variable fails the session, naming the variable, never a value.
- **Discovery:** `testpaths = ["tests/unit"]` stays, so `poetry run pytest` (unit and coverage) never collects the integration folder. The integration run names `tests/integration` explicitly.
- **Timeouts:** the unit default `timeout = 10` is too tight for a real send plus a Mailpit poll, so the script passes `--timeout=60`. The Mailpit wait (10 s) stays the per-case bound.
- **Verification:** `make clients-integration` locally, and the `clients_integration` CI job green. Check by hand once that a plain `poetry run pytest tests/integration` with no env skips every case.
- Clients are built with `allow_insecure_http=True` (plain HTTP on a non-loopback host).

### Performance & security

- **Tokens in memory only:** the session-scoped seed fixture creates the organizations, tokens and revoked token through the admin JSON API with `urllib`. No token file and nothing printed.
- **Error output:** a seed failure reports method, path, status and error code only, never a request or response body. No assertion compares a value that contains a token. The script uses `--tb=short` and never `-l`/`--showlocals`, so pytest never prints locals that hold tokens.
- **Runtime:** a handful of real sends, each bounded by the 10 s Mailpit wait and the 60 s per-test timeout. Most of the added CI time is the cold `poetry sync`.

### Backward compatibility

- The Node part of `clients-integration` and `integration.sh` stay unchanged.
- `make tests` and the `clients_integration` CI job take longer: the Python venv is installed in that job, and the suite runs. That is accepted; the spec rejects a second stack boot as the costlier option.
- `make clients-integration` now also needs the `darthjee/django:0.2.0` image, which `make clients-python-checks` already pulls.

### Alternative solutions

The spec's decisions are kept as they are:

- Separate Python seed with `urllib`, tokens in process memory (not a reuse of `integration_seed.mjs`). The `clients_python` container has no Node, and sharing tokens across containers would need a token file in the working tree.
- No separate `clients-python-integration` target or `clients_python_integration` CI job: either would boot and prepare the integration stack a second time.

## Benefits

- End-to-end proof of the Python client and its Django backend against the real API, run on every CI pipeline.
- Reuses the existing integration stack and CI job: no second stack boot.
