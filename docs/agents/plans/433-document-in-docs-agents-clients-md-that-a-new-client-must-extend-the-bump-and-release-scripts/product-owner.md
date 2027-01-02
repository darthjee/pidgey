# Plan: Document that a new client must extend the bump and release scripts

Main plan: [plan.md](plan.md)

## Overview
Documentation only. Follow the "Solution" section of the [issue](../../issues/433-document-in-docs-agents-clients-md-that-a-new-client-must-extend-the-bump-and-release-scripts.md).

## Context
Nothing says that adding a client also means adding it to `scripts/bump-version.sh` and `scripts/release.sh`. The Python client was added without either.

## Implementation Steps

### Step 1 — Add the checklist
Create `docs/agents/clients/new-client.md` with the three items and the points listed in the issue's "Solution". Check every claim against the current scripts, `.circleci/config.yml` tag filters and `docs/agents/scripts/`. Link to `../scripts/bump-version.md` and `../scripts/release.md`, pointing at their "Layout" sections.

### Step 2 — Index it
Add a row for `new-client.md` to the file table of `docs/agents/clients.md`.

## Files to Change
- `docs/agents/clients/new-client.md` — new checklist
- `docs/agents/clients.md` — table row

## Notes
- No change to scripts, CI or clients. Verify that the new links resolve.
