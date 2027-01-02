# Product Owner Plan: Add a --python-client target to scripts/release.sh

Main plan: [plan.md](plan.md)

## Shared contracts

The user-visible behaviour is in [infra.md](infra.md#shared-contracts).

## Implementation Steps

### Step 1 — Update the versioning statement
Replace "`scripts/release.sh` does not handle the Python client" under versioning with
`scripts/release.sh --python-client [X.Y.Z]` as the primary release path.

## Files to Change
- `docs/agents/clients/python.md` — as above
