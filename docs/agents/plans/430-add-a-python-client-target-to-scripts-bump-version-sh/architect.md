# Architect Plan: Add a python-client target to scripts/bump-version.sh

Main plan: [plan.md](plan.md)

## Shared contracts

- `scripts/bump-version.sh python-client [X.Y.Z]` updates `pyproject.toml` `version`, `_version.py`
  `__version__` and the `CHANGELOG.md` heading under `clients/python/`. `release.sh` is unchanged.

## Implementation Steps

### Step 1 — Update the deployment and layout docs
In `docs/agents/deployment/operations.md` ("Release the Python client", step 1) describe the bump
with the script instead of the hand edit. In `docs/agents/folder-structure.md` and
`docs/agents/architecture/repository-layout.md`, the `bump-version.sh` description names the Python
client too.

## Files to Change
- `docs/agents/deployment/operations.md`
- `docs/agents/folder-structure.md`
- `docs/agents/architecture/repository-layout.md`
