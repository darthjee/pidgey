# Spec index and specs table row

Create `docs/agents/specs/integrations.md`, the spec index, and list it in `docs/agents/specs.md`.

The index contains:

- **Title and status:** `# Integrations (spec)`, "Spec of a feature **not built yet**. Parent epic: #311", and the rule that where this spec and the as-built docs disagree on **current** behaviour, the as-built docs win.
- **Goal:** one short paragraph — integrations group SMTP connections (at most one active per integration); API tokens are linked to integrations at creation, immutably; `POST /v1/messages` sends through the first candidate integration among the token's links, or the one named by the optional selector; existing tokens are backfilled into a per-organization `default` integration so nothing changes for current clients.
- **Parts:** a table linking `integrations/data-model.md`, `integrations/admin-api.md`, `integrations/sending.md`, `integrations/frontend.md`, `integrations/rollout.md`, with one-line purpose each.
- **Decisions summary:** the #311 *Design decisions* table, condensed (entity, association by id, slug rules, token links lifecycle, no default integration, single-active per integration, integration `enabled`, deleting a linked integration refused, no-candidate failure, backfill, wire compatibility, test email untouched).
- **Scope:** in scope and explicitly out of scope (from #311), including the two existing Pending decisions this epic resolves (finer-grained scopes per sender in `api/authentication/api-tokens.md`; selecting a non-active connection in `email/smtp-connections.md`).
- **Alternatives considered:** the #311 table.
- **Performance and security:** the #311 section (one indexed query on the send path, organization isolation checked twice, no oracles, check order unchanged, smaller blast radius, no mass assignment, operator log, access).
- **Pending decisions:** the request selector, owned by #313, with its pinned constraints.
- **Fold-in map:** for each part, the as-built docs it folds into when its slice ships — data model → `organizations/data-model/` (new `integrations.md`, `api-token-integrations.md`, updated `smtp-connections.md`, `api-tokens.md`) and `email/smtp-connections.md`; admin API → `api/endpoints/pidgey-admin/` (new `integrations.md`, updated `smtp-connections.md`, `api-tokens.md`) and `api/endpoints/pidgey-admin.md`; sending → `api/endpoints/sending.md`, `email/failures.md`, `email/send-flow.md`, `api/conventions/errors.md`, `api/authentication/api-tokens.md`, `clients.md`, `clients/nodejs.md`, `specs/python-client/`; frontend → `frontend/screens.md`, `frontend/testing.md`; rollout → nothing permanent (deleted with the spec). State that the spec and its row are deleted once every part is folded in.

Then add a row to the *Specs* table of `docs/agents/specs.md`:

| Spec | Purpose |
| --- | --- |
| [integrations](specs/integrations.md) | Integrations grouping SMTP connections, linked to API tokens; token-scoped send resolution (epic #311). Not built yet; the request selector is owned by #313. |

## Files to Change

- `docs/agents/specs/integrations.md` — new spec index.
- `docs/agents/specs.md` — new row in the *Specs* table.
