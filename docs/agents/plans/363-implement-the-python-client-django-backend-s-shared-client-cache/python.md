# Python Plan: Implement the Python client Django backend's shared client cache

Main plan: [plan.md](plan.md)

## Shared contracts

You produce the cache, the key and the helper exactly as described in [plan.md > Shared contracts](plan.md#shared-contracts); `product-owner` documents them as built, so report any deviation to `architect`.

Read [django.md > Security and performance](../../specs/python-client/django.md#security-and-performance) and [django.md > Testing](../../specs/python-client/django.md#testing); the issue's Solution section records the decisions the spec leaves open.

## Steps

- [01 — Add the client cache module](python/01-add-the-client-cache-module.md)
- [02 — Wire the cache into the helper and the backend](python/02-wire-the-cache-into-the-helper-and-the-backend.md)
- [03 — Tests](python/03-tests.md)

## CI Checks

- `clients/python`: `make clients-python-checks` (runs `clients/scripts/python_checks.sh`: lock, ruff format/lint, mypy, pytest with 100 % coverage, smoke check; CI job: `clients_python_checks`, on Python 3.11, 3.12 and 3.15)

## Notes

- Do not change `PidgeyClient` or `_Pool`: they are already thread- and fork-safe, and `close()` is safe while another thread uses the client.
- The token must never cross into `_cache.py`: no factory, closure or `functools.partial` carrying it (a `partial`'s `repr` shows its arguments).
- Equivalent but unequal options (`https://x` vs `https://x/`, `5` vs `5.0`, absent vs default) give separate entries on purpose: no normalization.
- The unit tests start a scripted server per test, so the base URL (and the key) already differs between tests; the reset fixture is still needed for the eviction and fork tests and to close leftover clients.
