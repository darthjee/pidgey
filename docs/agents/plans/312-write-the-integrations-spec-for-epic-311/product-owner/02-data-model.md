# Data model part

Create `docs/agents/specs/integrations/data-model.md`, written like `docs/agents/organizations/data-model/smtp-connections.md` (column tables with Type / Null / Default / Notes, indexes, invariants, migrations).

Contents:

- **`integrations`:** `id` BIGINT PK; `organization_id` BIGINT FK → `organizations.id`, indexed; `slug` VARCHAR(64), unique `(organization_id, slug)`, format `[a-z0-9-]{1,64}`, immutable after creation; `name` VARCHAR(255), freely editable; `enabled` BOOLEAN default `true`; `created_at`, `updated_at`. No `type` column (non-SMTP providers are out of scope). Note that the case-insensitive collation cannot make two valid slugs collide because the format is lowercase only.
- **`smtp_connections` (target shape):** `integration_id` BIGINT FK → `integrations.id`, indexed, not unique (1:N); `name`, `host`, `port`, `encryption`, `username`, `password`, `from_address` unchanged; `active` BOOLEAN default `false`; generated stored `active_integration_id = IF(active, integration_id, NULL)` with a unique index, enforcing **at most one active connection per integration** as defense in depth (the activate endpoint still deactivates siblings first). `organization_id` and `active_organization_id` are removed in the target shape (when is in `rollout.md`).
- **`api_token_integrations`:** `api_token_id` BIGINT FK → `api_tokens.id`; `integration_id` BIGINT FK → `integrations.id`, indexed; PRIMARY KEY `(api_token_id, integration_id)`. Same-organization rule enforced by the repository inside the token-creation transaction (not expressible as an FK).
- **Deletes:** every FK is `ON DELETE RESTRICT` per `organizations/data-model/conventions.md`; deleting an integration (only allowed with no non-revoked token linked) removes the revoked tokens' links, then its SMTP connections, then the integration, explicitly in one transaction. Tokens are never hard-deleted.
- **Backfill (target state):** one integration per organization, `name` `Default`, slug `default`, enabled — for every organization, including those with no SMTP connection; every existing SMTP connection moved into it keeping its `active` flag; every existing token (revoked included) linked to it. Idempotent. The migration files and their order are described in `rollout.md`; link to it.
- **Edge cases** owned by the data model: slug reuse after deletion (allowed; only revoked tokens could have been linked to the deleted integration and none gains the new one); integration with zero or no active connection (valid, never a candidate); organization with no SMTP connection at backfill; revoked tokens at backfill.

## Files to Change

- `docs/agents/specs/integrations/data-model.md` — new spec part.
