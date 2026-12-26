# Product Owner Plan: Write the Python client consumer guide

Main plan: [plan.md](plan.md)

## Shared contracts

Link to the pages listed in [plan.md](plan.md#shared-contracts), which `python` writes first.

## Implementation Steps

### Step 1 — Index and API guide
Add one row per new page to the table in `docs/README.md` and name the Python library in its introduction. Name the Python guide next to the Node.js one in `docs/guides/pidgey-api/README.md`.

### Step 2 — Area doc
In `docs/agents/clients/python.md`, point to the guide for usage instead of `clients/python/README.md`, which stays the PyPI long description.

## Files to Change
- `docs/README.md` — new rows and introduction
- `docs/guides/pidgey-api/README.md` — link to the Python guide
- `docs/agents/clients/python.md` — usage pointer
