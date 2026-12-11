# Plan: Decide the owner of the consumer guides under docs/guides/

Issue: [342-decide-the-owner-of-the-consumer-guides-under-docs-guides.md](../../issues/342-decide-the-owner-of-the-consumer-guides-under-docs-guides.md)

## Overview
Record who owns each consumer guide under `docs/guides/` and `docs/README.md`, and who keeps a guide in sync with a behaviour change. Docs and agent-definition edits only; every file lives under `.claude/` or at the repo root, which `architect` owns, so no specialist is dispatched.

## Context
No agent scope lists `docs/guides/` today. Decided owners: `nodejs` → `docs/guides/pidgey-nodejs/`; `product-owner` → `docs/guides/pidgey-api/` and `docs/README.md`; `architect` owns no guide files and only routes guide work. No CLI guide for now (if added, `cli` owns it). The Python agent does not exist yet, so its ownership of `docs/guides/pidgey-python/` is recorded when it is created (#284 follow-up); the Python guide itself is a follow-up under #271.

## Implementation Steps

### Step 1 — Record ownership in the agent definitions
- `nodejs.md`: add `docs/guides/pidgey-nodejs/` to "Your scope"; in "Do NOT touch", name `docs/guides/pidgey-api/` and `docs/README.md` (`product-owner`).
- `product-owner.md`: add `docs/guides/pidgey-api/` and `docs/README.md` (the consumer-facing guides) to "You own"; in "Do NOT touch", name `docs/guides/pidgey-nodejs/` (`nodejs`).
- `backend.md`, `frontend.md`, `cli.md`, `infra.md`: extend "Do NOT touch" with `docs/guides/` (API guide and index: `product-owner`; client guides: the client agent).
- `architect.md`: in the specialist table, extend the `nodejs` and `product-owner` rows with their guides; state that `architect` owns no guide files and only routes guide work.

### Step 2 — State the sync rule
- `AGENTS.md` rule 2: the agent that changes behaviour updates, in the same change set, the guide it owns; for a guide it does not own (e.g. `backend` altering `/v1`), the guide's owner updates it and `architect` dispatches the owner in the same task; a change to the public `/v1` surface also triggers a check of every client guide. Mention owners in the Documentation table rows for the guides (`AGENTS.md:51-52`).
- `architect.md` "Check the docs" step (3) and the "Client work" bullets: reflect the same rule (e.g. the `/v1` OpenAPI bullet: `product-owner` updates the API guide, and `nodejs` the client guide, in the same PR).

## Files to Change
- `.claude/agents/nodejs.md`, `.claude/agents/product-owner.md`, `.claude/agents/backend.md`, `.claude/agents/frontend.md`, `.claude/agents/cli.md`, `.claude/agents/infra.md`, `.claude/agents/architect.md` — scope and "Do NOT touch" lists
- `AGENTS.md` — rule 2 and Documentation table owners

## Notes
- Verification is a consistency check: each folder under `docs/guides/` and `docs/README.md` appears in exactly one agent's scope, and every "Do NOT touch" list agrees. No code or CI checks apply.
- Do not create a Python agent, a Python guide or a CLI guide here.
