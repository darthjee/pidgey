# Nodejs Plan: Align the Node.js version wording of the pidgey-client README

Main plan: [plan.md](plan.md)

## Overview

Change the Node.js requirement line of the `pidgey-client` README so that it uses the same wording as the CLI README and the usage guide.

## Context

`clients/nodejs/README.md` says "Requires Node.js `>=22.12.0`." It is the only user-facing document that writes the minimum in npm `engines` range syntax. `clients/cli/README.md`, `docs/guides/pidgey-nodejs/*` and `docs/agents/deployment/operations.md` all say "Node.js 22.12 or later". `docs/agents/clients.md` already uses neutral wording ("their READMEs state the Node.js 22.12 minimum", fixed by #298) and needs no change.

## Implementation Steps

### Step 1 — Reword the README requirement line

In `clients/nodejs/README.md`, replace:

```text
Requires Node.js `>=22.12.0`.
```

with:

```text
Requires Node.js 22.12 or later.
```

Do not touch anything else. Leave the `engines` field in `package.json`, `docs/agents/clients.md` and the `engines.node` rows of the area-doc tables (`docs/agents/clients/nodejs.md`, `cli.md`) unchanged.

## Files to Change

- `clients/nodejs/README.md`: the Node.js requirement line (line 5), as described above.

## CI Checks

- `clients/nodejs`: `make clients-checks` (CI job: `clients_checks`). The pack file-list check is unaffected because the file set does not change; running the checks is optional for a prose-only change.

## Notes

- Verify by hand: `grep -n "22.12" clients/*/README.md` should show "Node.js 22.12 or later" for both packages.
- The published npm page picks up the new wording only from the next `pidgey-client` release. No release is needed for this change.
