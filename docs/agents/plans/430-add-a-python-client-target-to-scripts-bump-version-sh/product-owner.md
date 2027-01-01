# Product Owner Plan: Add a python-client target to scripts/bump-version.sh

Main plan: [plan.md](plan.md)

## Shared contracts

- `scripts/bump-version.sh python-client [X.Y.Z]` updates `pyproject.toml` `version`, `_version.py`
  `__version__` and the `CHANGELOG.md` heading under `clients/python/`. Default is the next patch of
  the `pyproject.toml` version. `release.sh` still does not handle the Python client.

## Implementation Steps

### Step 1 — Update the client docs
In `docs/agents/clients/python.md` ("Versioning and breaking changes") replace the statement that the
script does not cover the Python client. In `docs/agents/clients.md` ("Versioning") add
`python-client` to the `bump-version.sh` targets, describing what it updates (it differs from the
Node targets: no `package.json` or CLI lockfile).

## Files to Change
- `docs/agents/clients/python.md` — versioning section
- `docs/agents/clients.md` — versioning section
