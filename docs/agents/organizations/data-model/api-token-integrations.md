# API Token Integrations Table

Which integrations each API token is linked to (many-to-many). Conventions are in
[conventions.md](conventions.md).

Nothing reads the links yet and no endpoint exposes them: sending still resolves the
organization's active connection (see [specs/integrations.md](../../specs/integrations.md)).

## `api_token_integrations`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `api_token_id` | BIGINT | no | | FK → `api_tokens.id` |
| `integration_id` | BIGINT | no | | FK → `integrations.id`; indexed |

Indexes: primary key `(api_token_id, integration_id)`; `integration_id`
(`ix_api_token_integrations_integration_id`).

The table has no `id`, `created_at` or `updated_at`: the pair is the row's identity (see
[conventions.md](conventions.md#keys)).

## Rules

- **Same organization on both ends.** A foreign key cannot express it: a link is only inserted
  when the token and the integration share the same `organization_id`.
- **Written at token creation.** A new token is linked to its organization's
  [`default` integration](integrations.md#the-default-integration), in the same transaction as
  the token insert: a token is never stored without its link, and a link that cannot be written
  rolls the creation back.
- **Never changed afterwards.** Revoking a token keeps its links.
- **Previous release.** A token created by the previous release between `bin/migrate` and the
  release swap has no link; slice S2 runs the backfill again.

## Migrations

- `0014_create_api_token_integrations.sql` creates the table.
- `0019_backfill_api_token_integrations.sql` links every existing token, revoked ones included,
  to its organization's `default` integration (idempotent).

## Pending decisions

None.
