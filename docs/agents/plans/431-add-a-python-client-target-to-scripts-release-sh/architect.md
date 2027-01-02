# Architect Plan: Add a --python-client target to scripts/release.sh

Main plan: [plan.md](plan.md)

## Shared contracts

The user-visible behaviour is in [infra.md](infra.md#shared-contracts). Document it as
implemented.

## Implementation Steps

### Step 1 — Document the new target
In `operations.md`: the flag table, usage, release order, tag table and error messages
(including the already-tagged refusal); "Release the Python client" names the script as the
primary path, with the manual steps as fallback; remove the statements that the script does not
handle the Python client (in that section and at the end of the npm release section). Check the
other docs that mention `release.sh` for stale lists of targets.

## Files to Change
- `docs/agents/deployment/operations.md` — as above
- `docs/agents/deployment.md`, `docs/agents/folder-structure.md`, `docs/agents/architecture/repository-layout.md`, `docs/agents/deployment/known-gaps.md` — only where a statement about the script's targets is stale
