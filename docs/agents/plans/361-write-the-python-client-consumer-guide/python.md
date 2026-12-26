# Python Plan: Write the Python client consumer guide

Main plan: [plan.md](plan.md)

## Shared contracts

You produce the pages listed in [plan.md](plan.md#shared-contracts), with those names and titles. Write nothing outside `docs/guides/pidgey-python/` and `clients/python/`.

## Steps

- [01 — Hub and authentication](python/01-hub-and-authentication.md)
- [02 — Sending and Django](python/02-sending-and-django.md)
- [03 — Idempotency, errors and limits](python/03-idempotency-errors-limits.md)
- [04 — Verify and shorten the README](python/04-verify-and-shorten-readme.md)

## CI Checks
- `clients/python`: `make clients-python-checks` (CI job: `clients_python_checks`)

## Notes
- The code in `clients/python/src/pidgey_client/` wins over the specs and the README.
- Never link to `docs/agents/specs/`: #286 removes it.
- PyPI held only the yanked `0.0.0` when this was planned. The guide documents `0.1.0` regardless.
