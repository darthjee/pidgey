# Infra Plan: Add the Python client integration tests

Main plan: [plan.md](plan.md)

## Shared contracts

- Calls `clients/scripts/python_integration.sh` (written by `python`) in the `clients_python` service, no arguments, no environment variables. Non-zero exit means failure.
- The script's `poetry sync` writes `docker_volumes/clients_python_venv` and `docker_volumes/clients_python_poetry_cache`; CI must create them writable.

## Implementation Steps

### Step 1 — Run the Python integration in `make clients-integration`

Change the `clients-integration` target so both client runs sit inside the one failure guard. If the Node run fails, the Python run is skipped. On any failure `integration_app` is stopped and the target exits 1. On success it is stopped as before. The stack is started and prepared once (development.md rejects a separate target):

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

Make runs each recipe line in `/bin/sh`, so the continuation lines form one shell command and the `{ ...; }` grouping is POSIX. The `clients_python` service is on the default compose network, so `integration_app` and `mailpit-plain` resolve from it.

### Step 2 — Prepare the Python volumes in the `clients_integration` CI job

In `.circleci/config.yml`, job `clients_integration`, step "Prepare bind-mounted volumes": add `docker_volumes/clients_python_venv` and `docker_volumes/clients_python_poetry_cache` to the `mkdir -p` line. The existing `chmod -R a+rwX docker_volumes` covers them. `requires: [clients_checks, clients_python_checks]` is already in place, so leave the workflow unchanged.

Check the final "docker_volumes unchanged" step. If these folders hold tracked `.gitkeep` placeholders (see how `clients_python_checks` prepares them, and whether `docker_volumes/clients_python_*` are tracked), `poetry sync` must not remove them. A venv under `.venvs/` does not touch a `.gitkeep` at the folder root, so no extra step is expected. Verify against what `clients_python_checks` does.

## Files to Change

- `Makefile` — `clients-integration` target: chain the Python run inside the failure guard.
- `.circleci/config.yml` — `clients_integration` job: create the two Python volume folders.

## CI Checks

- Whole stack: `make clients-integration` (CI job: `clients_integration`).

## Notes

- `make tests` already calls `clients-integration`, so it now also runs the Python suite. The extra time is mostly a cold `poetry sync` in CI.
- The Node part of the target and `integration.sh` stay unchanged.
