# Python Plan: Add the Python client integration tests

Main plan: [plan.md](plan.md)

## Shared contracts

- Produces `clients/scripts/python_integration.sh` (executable, no arguments, any working directory), run by `infra`'s Makefile change in the `clients_python` service. Non-zero exit means failure.
- The script defaults `PIDGEY_INTEGRATION_URL=http://integration_app` and `PIDGEY_INTEGRATION_MAILPIT_URL=http://mailpit-plain:9025`, and exports `PIDGEY_INTEGRATION=required`.
- Its `poetry sync` writes the `clients_python_venv` and `clients_python_poetry_cache` volumes, which `infra` creates in CI.

## Steps

- [01 — Integration support: gating, seed and Mailpit helper](python/01-integration-support.md)
- [02 — Library cases](python/02-library-cases.md)
- [03 — Django case](python/03-django-case.md)
- [04 — `python_integration.sh`](python/04-integration-script.md)

## CI Checks

- `clients/python` lint and types (ruff and mypy cover `tests/`, so the new folder too): `make clients-python-checks` (CI job: `clients_python_checks`).
- End to end: `make clients-integration` (CI job: `clients_integration`).

## Notes

- `testpaths = ["tests/unit"]` stays, so `coverage run -m pytest` in `python_checks.sh` never collects the integration folder. The integration run names `tests/integration` explicitly and never counts for coverage.
- Ruff selects `S`: `urllib.request.urlopen` triggers `S310`. Add a targeted `# noqa: S310` (the URL comes from the trusted env) or a `tests/integration/**` per-file ignore, whichever reads better. Do not widen the existing `tests/**` ignore.
- mypy is strict for `src` and only relaxes untyped defs in `tests.*`. Make `tests/integration/` and `tests/integration/django/` packages (`__init__.py`) so the override applies, as `tests/unit/` does.
- `409 IDEMPOTENCY_KEY_IN_USE` is not covered, as in Node.
- Mirror the Node spec `clients/nodejs/specs/integration/Send_spec.js` and the helpers in `clients/scripts/integration_support.mjs` and `integration_seed.mjs`; they are the reference behaviour.
