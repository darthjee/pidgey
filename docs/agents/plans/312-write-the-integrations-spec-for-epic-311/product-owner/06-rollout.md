# Rollout part

Create `docs/agents/specs/integrations/rollout.md`: backward compatibility, the deploy-order constraint and the forced slice order. This part is temporary by nature and is not folded into the as-built docs; it is deleted with the spec.

Contents:

- **Backward compatibility:** `/v1` route, payload, status codes, error codes and success body unchanged; only the `NO_SMTP_CONNECTION` message changes; existing tokens keep sending through the same connection via `default`. Admin API reshaped without shims (consumed only by the bundled frontend, shipped in the same release; an open tab on the old frontend may see a `404` until reloaded). Clients need no release before S5; only fixtures/specs asserting the old message text change.
- **Deploy-order constraint:** the release runs `bin/migrate` in staging **before** the swap while the previous release still serves (`deployment/pipeline.md`), so every migration must be compatible with the code of the release before it. Expand first, contract later; migrations are forward-only and one statement per file.
- **Slices, in forced order**, each with its content and ordering constraint (from #311 *Epic decomposition*):
  - S1 — expand + backfill: new tables, **nullable** `smtp_connections.integration_id`, `active_integration_id` + unique index, `default` integration per organization, connections moved, tokens linked; old columns and the organization-level unique index stay; code places new connections and new tokens in `default`.
  - S2 — token links on creation (`integrationIds`, `integrations` item field, read-only `GET /integrations.json`, token-creation multi-select); its release re-runs the idempotent backfill once, to catch rows written by the previous code during S1's migrate-to-swap window.
  - S3 — token-scoped resolution and the new `NO_SMTP_CONNECTION` message (client docs/specs/fixtures updated).
  - S4 — integration management (CRUD, enable/disable, nested connection routes, activation scoped to the integration, integration screens); code stops reading `smtp_connections.organization_id` / `active_organization_id`; its migration drops the organization-level unique index (the live S3 code still deactivates siblings per organization, so it keeps the invariant on its own).
  - S5 — request selector on `/v1` (after #313 and S3).
  - S6 — contract: `integration_id NOT NULL`, drop `smtp_connections.organization_id` and the `active_organization_id` column, in a release after S4 is live.
- **Rollback:** every schema change up to S5 is additive, so redeploying the previous release keeps working; S6 is the point of no return.
- **Rollout tests:** S1 leaves the previous release's queries working; re-running the backfill catches rows inserted after the first run without duplicates.
- **Spec removal:** each slice folds its part into the as-built docs (see the fold-in map in the index); once all slices are merged, delete `docs/agents/specs/integrations*` and its row in `docs/agents/specs.md`.

## Files to Change

- `docs/agents/specs/integrations/rollout.md` — new spec part.
