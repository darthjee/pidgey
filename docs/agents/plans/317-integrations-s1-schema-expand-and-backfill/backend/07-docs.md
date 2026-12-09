# Docs fold-in

Fold the data-model part of the spec into the as-built docs for what S1 builds, naming the new rules; leave what later slices build to them.

- `docs/agents/organizations/data-model.md` — overview with `integrations` and `api_token_integrations`.
- `docs/agents/organizations/data-model/integrations.md` — new: table, indexes, `default` integration created at registration (and by the backfill).
- `docs/agents/organizations/data-model/api-token-integrations.md` — new: table, composite primary key (record the exception in `conventions.md`), same-organization rule, links written at token creation.
- `docs/agents/organizations/data-model/smtp-connections.md` — `integration_id` (nullable until S6) and `active_integration_id`; `organization_id` / `active_organization_id` still present.
- `docs/agents/organizations/data-model/api-tokens.md` — each new token is linked to its organization's `default` integration.
- `docs/agents/organizations/data-model/conventions.md` — composite-key exception.
- `docs/agents/specs/integrations/rollout.md` — replace the S1 **Pending decision** with the decision (at registration, plus the fallback removed in S2), and note S2 removes the fallback.
- Other docs that describe registration (e.g. `organizations/entities.md`, auth registration docs) — mention the `default` integration.

## Files to Change

- `docs/agents/organizations/data-model.md`
- `docs/agents/organizations/data-model/integrations.md` — new
- `docs/agents/organizations/data-model/api-token-integrations.md` — new
- `docs/agents/organizations/data-model/smtp-connections.md`
- `docs/agents/organizations/data-model/api-tokens.md`
- `docs/agents/organizations/data-model/conventions.md`
- `docs/agents/specs/integrations/rollout.md`
