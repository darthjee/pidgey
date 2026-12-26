# Product Owner Plan: Write the spec for client version logging

Main plan: [plan.md](plan.md)

## Overview
Turn the "Decisions for the spec" section of the issue into the spec hub, and add its row to the docs index.

## Context
Epic #401 adds one application log line per `POST /v1/messages` with the client type and version, and has the clients send their version in `User-Agent`. The pipeline spec rules are in `docs/agents/specs.md`, section "Pipeline specs".

planned without the declared spec at `docs/agents/specs/client-version-logging.md` by user choice in discuss-issue (this plan is what creates it).

## Implementation Steps

### Step 1 — Write the spec hub
Create `docs/agents/specs/client-version-logging.md` as a single file (no `## Parts`):

- Directly under the H1, the fields `- **Status:** Ready`, `- **Origin:** #401` and `- **Folded by:** #404`.
- Sections covering every item of the issue's "Decisions for the spec": goal and scope (including what is out of scope, from #401), log line, where it is written, reading the `User-Agent`, Node.js library and CLI, Python library, releases and compatibility, testing.
- A `## Fold map` with `hub:` rows. Every `##` section except `## Fold map` must appear in a row, using the exact section names. Destinations follow the issue's fold map table.

### Step 2 — Index the spec
Add the row for `specs/client-version-logging.md` to the Specs table of `docs/agents/specs.md`, with Status `Ready` and a one-line purpose naming epic #401.

## Files to Change
- `docs/agents/specs/client-version-logging.md` — new spec hub
- `docs/agents/specs.md` — new row in the Specs table

## Notes
- The spec goes straight to `Ready` because the split has no enhancement issues.
- `docs/agents/specs.md` is documentation, so no CI check applies.
