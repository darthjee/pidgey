# Plan: Add a usage guide for the pidgey-client Node.js library

Issue: [295-add-a-usage-guide-for-the-pidgey-client-node-js-library.md](../../issues/295-add-a-usage-guide-for-the-pidgey-client-node-js-library.md)

## Overview

Add a consumer-facing guide tree for `pidgey-client` at `docs/guides/pidgey-nodejs/`: a hub plus five parts (`authentication.md`, `sending.md`, `idempotency.md`, `errors.md`, `limits-and-compatibility.md`). It mirrors the anatomy of `docs/guides/pidgey-api/` and links to that tree for wire-level rules instead of restating them. Shorten `clients/nodejs/README.md` (the npm page) to a pointer, and register the new tree in `docs/README.md`, `AGENTS.md` and the folder-layout docs. This is documentation only: nothing under `lib/`, `dist/`, `types/` or `source/` changes, and there is no version bump.

## Agents involved

- [product-owner](product-owner.md) — writes the guide tree, the `docs/README.md` rows, the `pidgey-api` hub sentence and the `AGENTS.md` registration (as in #290).
- [nodejs](nodejs.md) — shortens `clients/nodejs/README.md` and runs the pack check.

The coordinator (`architect`) owns `docs/agents/folder-structure.md` and `docs/agents/architecture/repository-layout.md`. In #290, those two one-line edits were made by the architect, outside the specialists' scopes. See [Architect follow-up](#architect-follow-up).

## Shared contracts

- **Guide hub URL** (used by the npm README): `https://github.com/darthjee/pidgey/blob/main/docs/guides/pidgey-nodejs/README.md`. The README must use this absolute URL, never a relative path.
- **File names** of the tree, fixed: `docs/guides/pidgey-nodejs/README.md`, `authentication.md`, `sending.md`, `idempotency.md`, `errors.md`, `limits-and-compatibility.md`.
- **Content moved out of the README, and where it now lives**:
  - options table → `sending.md`
  - cleartext transport → `authentication.md`
  - errors, client-local codes, `possiblySent`, retries → `errors.md`
  - abort and timeout → `sending.md`
  - connections → `sending.md` (closing `Connections` section)
  - TypeScript → hub `## TypeScript`
  - "For contributors" paragraph → dropped (already in `docs/agents/clients/nodejs.md`).
- **Snippet conventions** (both agents):
  - ESM only.
  - `import { PidgeyClient, PidgeyError } from 'pidgey-client';`
  - Token from `process.env.PIDGEY_TOKEN`.
  - `baseUrl: 'https://pidgey.example.com'`.
  - Addresses at `example.com`.
  - No literal token.
- **Minimum version line**: `pidgey-client` `0.1.0` on Node.js 22.12 or later.

## Architect follow-up

Done by the coordinator in the same change set, after the specialists finish:

- `docs/agents/folder-structure.md`: in the `docs/README.md`, `docs/guides/` row, name the second folder: [`guides/pidgey-nodejs/`](../guides/pidgey-nodejs/README.md), for users of the `pidgey-client` library.
- `docs/agents/architecture/repository-layout.md`: in the `docs/README.md`, `docs/guides/` row, widen "for users of the `/v1` API" so it also covers the users of the official Node.js library.
- Cross-check before the PR:
  - every relative link in the six new files resolves on disk;
  - no file under `docs/guides/pidgey-nodejs/` contains `pidgey-cli` (`grep -rn pidgey-cli docs/guides/pidgey-nodejs` is empty).

## Notes

- There is no automated suite for docs. Verification is manual (issue, Testing section) and is done by product-owner for the snippets and by nodejs for the pack check.
- The retry policy is the main drift risk. `errors.md` must not contain a per-code table; it links to `../pidgey-api/building-a-client.md`.
- The `pidgey-cli` package must not be named anywhere in the new tree.
