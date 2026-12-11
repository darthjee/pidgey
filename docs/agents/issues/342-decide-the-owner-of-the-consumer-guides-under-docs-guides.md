# Issue: Decide the owner of the consumer guides under docs/guides/

## Description

Decide who owns the consumer-facing guides under `docs/guides/` for the client packages, and record it in the agent definitions and docs.

- Spun off from #284 (Python client specialist agent), which left guides out of its scope.
- No agent's scope lists `docs/guides/` today: `architect.md` owns `docs/agents/` minus the area docs, `product-owner.md` owns the area docs, and the client agents own only their package folders.
- The Node.js guide `docs/guides/pidgey-nodejs/` was added after the Node epic by #295 and has been edited by later fixes (#299, #319) without a recorded owner. The API guide `docs/guides/pidgey-api/` and the index `docs/README.md` have no recorded owner either.
- A Python client guide (`docs/guides/pidgey-python/`) is likely to follow epic #271, so the owner should be decided before then.

## Problem

`AGENTS.md` asks agents to update the affected files of `docs/guides/` in the same change set as a behaviour change, but no agent owns them. So it is unclear who writes a new guide and who reviews guide edits, and `architect` cannot route guide work.

## Expected Behavior

- Each guide folder under `docs/guides/` (and `docs/README.md`) has a recorded owner.
- The owning agent definitions under `.claude/agents/` and `architect.md`'s specialist table list it; the other agents' "Do NOT touch" lists stay consistent.
- The rule for keeping a guide in sync with a behaviour change says who does it.
- The Python client guide is stated as a follow-up of #271.

## Solution

**Owners**
- `docs/guides/pidgey-nodejs/` → `nodejs`; a future `docs/guides/pidgey-python/` → the Python client agent, by the same rule (recorded when that agent is created, per the #284 follow-up).
- `docs/guides/pidgey-api/` and `docs/README.md` → `product-owner`: the API guide is the consumer-facing contract of `/v1`, and the index is the consumer-facing entry point, mirroring `product-owner` owning `specs.md` for `docs/agents/`.
- `architect` owns no guide files; it routes guide work and coordinates cross-cutting changes (e.g. an API change needing the API guide plus every client guide).
- No consumer guide for `clients/cli/` for now (README and `--help` suffice); if one is added, `cli` owns it.
- Rejected: `architect` owning everything; `product-owner` owning client guides too (lacks package-level knowledge).

**Sync rule** — reword `AGENTS.md` rule 2 and `architect.md`'s "Check the docs" step: the agent that changes behaviour updates, in the same change set, the guide it owns; for a guide it does not own (e.g. `backend` altering `/v1`), the owner updates it and `architect` dispatches the owner in the same task. A change to the public `/v1` surface also triggers a check of every client guide.

**Files to change**
- `.claude/agents/nodejs.md`: add `docs/guides/pidgey-nodejs/` to the scope.
- `.claude/agents/product-owner.md`: add `docs/guides/pidgey-api/` and `docs/README.md` to the scope.
- `.claude/agents/architect.md`: reflect guide ownership in the specialist table and update "Check the docs".
- "Do NOT touch" lists of `backend`, `frontend`, `cli`, `infra`, `nodejs`, `product-owner`: name `docs/guides/` and its owner.
- `AGENTS.md` rule 2 wording (and the Documentation table if it should mention owners).

**Python guide** — out of scope here; creating it is a follow-up sub-issue of #271 once the Python client exists, as the Node.js guide followed its epic.

**Scope and testing** — docs and agent-definition edits only; no behaviour change, existing guide content untouched. Verification is a consistency check: every folder under `docs/guides/` and `docs/README.md` appears in exactly one agent's scope, and all "Do NOT touch" lists agree.

## Benefits

- Clear routing of guide work by `architect` and clear authorship/review of guide edits.
- The Python guide has an owner decided before it is written.
