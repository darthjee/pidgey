# Plan: Enhance the Python client specs: specialist agent

Issue: [284-enhance-the-python-client-specs-specialist-agent.md](../../issues/284-enhance-the-python-client-specs-specialist-agent.md)

## Overview

Docs-only. Record the decisions of #284 — a new `python` specialist agent owning
`clients/python/` — in a new spec detail file, `docs/agents/specs/python-client/agent.md`, and
close the #284 **Pending decision** in the spec hub. No agent file, code, CI or `AGENTS.md`
change: the agent itself is created by a later implementation sub-issue of #271.

## Context

- The spec hub `docs/agents/specs/python-client.md` holds the `## Ownership` section with the
  `**Pending decision** (#284)` marker, and a `#284` row in the `## Pending decisions` table.
- `testing.md` (CI section) and `packaging.md` (Location) point at #284 for the owning agent.
- The issue's `## Decisions` section is the source for every decision; transcribe it, do not
  re-decide. Model the agent description on `.claude/agents/nodejs.md`.
- `docs/agents/specs/` is outside `product-owner`'s listed scope, so `architect` (the issue
  owner) does the work; no specialist agent has work in this plan.
- Guide ownership (`docs/guides/`) is out of scope: decided by #342.

## Steps

- [01 — Write the agent detail file](plan/01-write-agent-detail-file.md)
- [02 — Close the decision in the spec hub](plan/02-close-hub-decision.md)
- [03 — Reword the #284 references in the detail files](plan/03-reword-detail-references.md)

## Notes

- Verification (from the issue): `grep -rn "#284" docs/agents/specs` matches only the decision
  record (for example "decided by #284"), never a `**Pending decision** (#284)` marker or a
  `#284` row in the hub's **Pending decisions** table; every relative link in the changed files
  resolves (check each `](…)` target and anchor by hand or with a small script).
- No CI job checks `docs/agents/`; `make tests` is unaffected.
- Keep the hub's conventions: wrap lines at about 100 columns, English only, examples with
  placeholder values only.
