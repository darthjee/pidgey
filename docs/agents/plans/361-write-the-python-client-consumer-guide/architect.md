# Architect Plan: Write the Python client consumer guide

Main plan: [plan.md](plan.md)

## Shared contracts

Link to the pages listed in [plan.md](plan.md#shared-contracts), which `python` writes first.

## Implementation Steps

### Step 1 — Register the guide
Add a row for the guide to the documentation table of `AGENTS.md` (owner `python`), and add it to the `docs/guides/` row of `docs/agents/folder-structure.md`.

### Step 2 — Agent definition
In `.claude/agents/python.md`, drop the "once it exists" and "Create it only when an issue asks for it" wording.

## Files to Change
- `AGENTS.md` — documentation table
- `docs/agents/folder-structure.md` — guides row
- `.claude/agents/python.md` — guide wording
