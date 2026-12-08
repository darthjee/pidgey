# Issue: Write the integrations spec for epic #311

## Description

Write the forward-looking spec for epic #311 (*Group SMTP connections into integrations linked to API tokens*) under `docs/agents/specs/`, so every implementation slice (S1–S6) works from one written contract instead of the epic's issue body. Documentation only: no code, schema or test change.

## Problem

Epic #311 settled its design through an enhancement dialogue, but the decisions live only in the GitHub issue body. Issue bodies are not part of the repository docs, are hard to diff, and are not what agents read when they implement a slice. Per `AGENTS.md`, a forward-looking design that is agreed but not built belongs in `docs/agents/specs/`, listed in `docs/agents/specs.md`. Without it, S1–S6 would each re-derive the contract from a long issue body, and drift between slices is likely.

The first draft of this issue also predates the last decisions taken in #311 (deletions are explicit under `ON DELETE RESTRICT` rather than cascades, deleting a linked integration is refused with `409 INTEGRATION_IN_USE`, the deploy-order constraint and the extra slice S6), so the spec must follow the **final** #311 body, not this issue's original summary.

## Expected Behavior

- `docs/agents/specs/integrations.md` exists as the spec index: status (not built), parent epic #311, goal, summary of decisions, links to each part, and the open point owned by #313 marked as a **Pending decision**.
- One part file per area under `docs/agents/specs/integrations/` (see Solution), each matching every decision recorded in the final #311 body.
- `docs/agents/specs.md` lists the new spec in its *Specs* table.
- Where the spec and the as-built docs disagree on **current** behaviour, the as-built docs win (same rule as the python-client spec).
- No code, migration, test or fixture change.

## Solution

Create `docs/agents/specs/integrations.md` (index) and these parts:

- `docs/agents/specs/integrations/data-model.md` — the `integrations` table (id, organization, immutable `slug` `[a-z0-9-]{1,64}` unique per organization, `name`, `enabled`); `smtp_connections` as 1:N connections of an integration with at most one active per integration (generated `active_integration_id`, unique); the many-to-many `api_token_integrations` by id; `ON DELETE RESTRICT` with explicit deletes in one transaction, per the data-model conventions; the per-organization `default` integration backfill.
- `docs/agents/specs/integrations/admin-api.md` — integration routes (list, create, show, rename-only `PATCH`, delete refused with `409 INTEGRATION_IN_USE` while a non-revoked token is linked, enable, disable) and the integration item; SMTP connection shallow nesting (list/create under `/integrations/:integrationId/`, member routes unchanged, organization-wide list removed, read-only `integrationId`, activation scoped to the integration); `integrationIds` on `POST /api-tokens.json` (required, non-empty, deduplicated, one `400 VALIDATION_FAILED` message for empty/unknown/foreign ids, inserted in one transaction) and the read-only `integrations` field on the token item; immutable links; operator log lines.
- `docs/agents/specs/integrations/sending.md` — token-scoped resolution (linked → enabled → has an active connection → selector → first by integration id), no default integration, the no-candidate contract (`409 NO_SMTP_CONNECTION` kept, message `No SMTP connection is available for this API token`, one code for every cause, no detail), unchanged authentication/scope order and send-time checks, idempotency replay never re-resolving, the selector as a Pending decision owned by #313.
- `docs/agents/specs/integrations/frontend.md` — integration screens (list, create with name and slug, rename, enable/disable, delete with its `409`), SMTP connections managed inside an integration, mandatory integration multi-select on token creation, read-only links on the token list, fixtures copied from the admin API examples.
- `docs/agents/specs/integrations/rollout.md` — backward compatibility, the deploy-order constraint (`bin/migrate` runs in staging while the previous release still serves, so every migration must be compatible with the code already live), the expand/contract migration sequence, the forced order of slices S1–S6 with each slice's ordering constraint, the idempotent backfill re-run in the S2 release, and S6 as the point of no return. The implementation sub-issues created later with `/arcanum-split-issue 311` point at this part.

### Decisions for this spec

| Decision | Choice |
| --- | --- |
| Level of detail | Written in the **as-built docs' style**: full endpoint sections with request/response examples, items, error tables, edge cases and testable rules, like `api/endpoints/pidgey-admin/*.md`. Each slice then mostly moves text into the as-built docs, and the admin API examples become the frontend fixtures. |
| Rollout | Its own part, `rollout.md`, rather than folded into `data-model.md`. |
| Cross-cutting content | The alternatives considered and the security/performance summary live in the **index**; every pinned edge case lives in the part it concerns (data model, admin API, sending, frontend), not in a separate part. |
| Pending decision | The request selector is marked **Pending decision** in the index and in `sending.md`, owned by #313; the pinned constraints already known (selector names an integration by `slug`, narrows but never bypasses enabled/active, foreign slug answers like a non-existent one) are written down. |
| Owner | **product-owner** writes the spec (area docs under `docs/agents/` are its scope); **architect** reviews that it matches the final #311 body. |

The spec index states, for each part, which as-built docs it will fold into when its slice ships (e.g. `organizations/data-model/`, `api/endpoints/pidgey-admin/`, `api/endpoints/sending.md`, `email/smtp-connections.md`, `email/failures.md`, `frontend/screens.md`), so that each slice knows which docs to update and the spec can be deleted once all of them have.

## Benefits

- One reviewed, diffable contract for S1–S6, read by the agents that implement them.
- Decisions can be amended by PR before implementation starts, instead of by editing an issue body.
- A clear fold-in map makes removing the spec at the end of the epic mechanical.
