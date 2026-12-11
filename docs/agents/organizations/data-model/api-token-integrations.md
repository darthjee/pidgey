# API Token Integrations Table

Which integrations each API token is linked to (many-to-many). Conventions are in
[conventions.md](conventions.md).

The links are shown on the
[API token item](../../api/endpoints/pidgey-admin/api-tokens.md#api-token-item), and sending only
uses the integrations linked to the token (see
[connection resolution](../../api/endpoints/sending.md#connection-resolution)).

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
- **Written at token creation.** A new token is linked to exactly the integrations named by the
  [request](../../api/endpoints/pidgey-admin/api-tokens.md#post-api-tokensjson), at least one,
  in the same transaction as the token insert: a token is never stored without its links, and a
  link that cannot be written rolls the creation back.
- **Never changed afterwards.** Revoking a token keeps its links. The only removal is the
  [deletion of an integration](integrations.md#deletion), possible when only revoked tokens are
  linked to it.

## Migrations

- `0014_create_api_token_integrations.sql` creates the table.
- `0019_backfill_api_token_integrations.sql` links every existing token, revoked ones included,
  to its organization's `default` integration (idempotent).
- `0022_rerun_backfill_api_token_integrations.sql` runs the backfill again with a tighter
  condition: only tokens with **no link at all** are linked to `default`, so a token that
  already has links is never widened. It covers tokens written without a link by the release
  before the links existed.
- `0027_rerun_backfill_api_token_integrations.sql` runs it a last time, only for **non-revoked**
  tokens with no link at all: a revoked token that lost its links to a deleted integration stays
  without any.

## Pending decisions

None.
