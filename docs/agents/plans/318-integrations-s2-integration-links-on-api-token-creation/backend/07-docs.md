# Fold the spec into the as-built docs

Per the [fold-in map](../../../specs/integrations.md#fold-in-map), document only what S2 builds:

- `docs/agents/api/endpoints/pidgey-admin/api-tokens.md`:
  - the item's `integrations` field;
  - `integrationIds` with its rules and the three messages;
  - the transaction and `FOR SHARE` lock;
  - immutable links;
  - updated examples, copied from `specs/integrations/admin-api.md`.
- New `docs/agents/api/endpoints/pidgey-admin/integrations.md`: `GET /integrations.json` and the integration item. Link it from `api/endpoints/pidgey-admin.md`.
- `docs/agents/api/conventions/validation.md`: add the `<field> must be an array` and `each value in <field> must be an integer` templates.
- `docs/agents/organizations/data-model/integrations.md`: drop the "Temporary fallback" bullet, and say that the default is created only at registration and by the backfill. Mention the `0020`–`0022` re-run and the tightened token-link condition. Update `api-tokens.md` / `api-token-integrations.md` under `organizations/data-model/` if they mention the default link on create.
- Spec: in `specs/integrations/admin-api.md`, replace the **Pending decision** on the `integrationIds` message with the decided messages. In `specs/integrations/rollout.md` §S2, note the tightened `0022` condition. Mark in the spec that S2's parts are built, following how S1 (#317) did it.
- `docs/agents/persistence.md` and other migration lists, if they enumerate migrations.

## Files to Change
- `docs/agents/api/endpoints/pidgey-admin/api-tokens.md`
- `docs/agents/api/endpoints/pidgey-admin/integrations.md` — new
- `docs/agents/api/endpoints/pidgey-admin.md`
- `docs/agents/api/conventions/validation.md`
- `docs/agents/organizations/data-model/integrations.md` (and sibling data-model docs as needed)
- `docs/agents/specs/integrations/admin-api.md`, `docs/agents/specs/integrations/rollout.md`
