# architect Plan: Fold the Python client specs into the as-built docs

Main plan: [plan.md](plan.md)

## Shared contracts
Links to the anchors in the main plan.

## Implementation Steps

### Step 1 — Deployment docs and agent definitions
Repoint the spec links in `docs/agents/deployment/` and add any missing release-chain content.
Repoint the links in `.claude/agents/{architect,nodejs,python}.md` and drop the "until they are
folded" wording.

### Step 2 — Verify
No file outside closed issue files and this plan references `specs/python-client`, and every
relative link and anchor in the touched files resolves.

## Files to Change
- `docs/agents/deployment/pipeline.md`, `docs/agents/deployment/known-gaps.md`
- `.claude/agents/architect.md`, `.claude/agents/nodejs.md`, `.claude/agents/python.md`
