# Product-owner Plan: Add a usage guide for the pidgey-client Node.js library

Main plan: [plan.md](plan.md)

## Shared contracts

- Produce the six files under `docs/guides/pidgey-nodejs/` with exactly these names: `README.md`, `authentication.md`, `sending.md`, `idempotency.md`, `errors.md`, `limits-and-compatibility.md`. The npm README links to `https://github.com/darthjee/pidgey/blob/main/docs/guides/pidgey-nodejs/README.md`, so the hub path is fixed.
- The tree takes over every consumer topic removed from `clients/nodejs/README.md`:
  - options, abort/timeout and connections → `sending.md`
  - cleartext transport → `authentication.md`
  - errors, client-local codes, `possiblySent` and retries → `errors.md`
  - TypeScript → hub
- Snippet conventions:
  - ESM only.
  - `import { PidgeyClient, PidgeyError } from 'pidgey-client';`
  - Token from `process.env.PIDGEY_TOKEN`.
  - `baseUrl: 'https://pidgey.example.com'`.
  - Addresses at `example.com`.
  - No literal token.

## Steps

- [01 — Write the hub](product-owner/01-write-the-hub.md)
- [02 — Write authentication and sending](product-owner/02-write-authentication-and-sending.md)
- [03 — Write idempotency, errors and limits](product-owner/03-write-idempotency-errors-and-limits.md)
- [04 — Register the tree](product-owner/04-register-the-tree.md)
- [05 — Verify the snippets and the cross-checks](product-owner/05-verify.md)

## Notes

- Sources of truth to read before writing:
  - `clients/nodejs/README.md` (current consumer text, to be moved);
  - `docs/agents/clients/nodejs.md` (as-built behaviour);
  - `docs/agents/clients.md` (Versioning, What is breaking, Compatibility);
  - `clients/nodejs/lib/*.js`;
  - every file of `docs/guides/pidgey-api/` (anatomy and the pages to link).
- Every part follows the `pidgey-api` anatomy: Title Case `#` title, a `**Minimum version:**` line, a 2–4 line intro, `## Prerequisites`, `## Quick Start`, topic sections, `## Quick reference`, `## Limitations`, and the footer `[← Back to the index](./README.md)`.
- Never restate a wire-level rule owned by `pidgey-api/`; link it. The ownership table in the issue (Solution → "What each part owns, and what it delegates") is binding.
- `docs/agents/folder-structure.md` and `docs/agents/architecture/repository-layout.md` are architect-owned. Leave them to the coordinator.
