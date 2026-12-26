# Python Plan: Add the integration selector to the Python client

Main plan: [plan.md](plan.md)

## Shared contracts

Produce the contract in [plan.md](plan.md#shared-contracts) exactly; `product-owner` documents it.

## Steps

- [01 — Library argument](python/01-library-argument.md)
- [02 — Django backend keyword](python/02-django-backend-keyword.md)
- [03 — Integration tests, README and changelog](python/03-integration-tests-and-package-docs.md)

## CI Checks
- `clients/python/`: `make clients-python-checks` (CI job: `clients_python_checks`)
- `clients/python/tests/integration/`: `make clients-integration` (CI job: `clients_integration`)

## Notes
- Coverage must stay at 100 % (lines and branches).
- No new source file, so `wheel-files.txt` changes only if the checks say so; no dependency change.
