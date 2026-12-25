# product-owner Plan: Add the release script entrypoint, arguments and help

Main plan: [plan.md](plan.md)

## Shared contracts
A repeated target flag: `<flag> given more than once. See --help.`, exit `2`.

Spec: [Release Script (spec)](docs/agents/specs/release-script.md)
Spec revision: `sha256:cb9e9109315e3a2a199cc1d3290ab8cebf1423c78562512b4e276ae21a803a36`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Add the validation row
Add the repeated-target-flag row to the hub's "Validation errors" table. Keep `Status: Ready` and the section names. The other parsing rules stay in the issue.

Relies on: [release-script.md](docs/agents/specs/release-script.md), "Validation errors".

## Files to Change
- `docs/agents/specs/release-script.md` — one table row.
