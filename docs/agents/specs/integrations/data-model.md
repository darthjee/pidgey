# Integrations: Data Model (spec)

Part of the [integrations spec](../integrations.md) (**not built yet**, epic #311). The shared
conventions (keys, `ON DELETE RESTRICT`, timestamps, charset) are in
[organizations/data-model/conventions.md](../../organizations/data-model/conventions.md); the
current tables in
[organizations/data-model.md](../../organizations/data-model.md).

This part describes the **target** shape. How and when the schema gets there is in
[rollout.md](rollout.md).

## Overview

```text
organizations 1──N integrations 1──N smtp_connections      (at most one active per integration)
organizations 1──N api_tokens   N──N integrations          (through api_token_integrations)
```

## `integrations`

A named sender of an organization: it groups SMTP connections and is what an API token is
linked to.

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | BIGINT | no | auto | PK |
| `organization_id` | BIGINT | no | | FK → `organizations.id`; indexed |
| `slug` | VARCHAR(64) | no | | Public, stable name used by the [request selector](sending.md#request-selector); format `[a-z0-9-]{1,64}`; **immutable** after creation |
| `name` | VARCHAR(255) | no | | Display name, freely editable |
| `enabled` | BOOLEAN | no | `true` | Integration-level on/off, independent from which connection is active |
| `created_at` | DATETIME | no | now | |
| `updated_at` | DATETIME | no | now, on update | |

Indexes: `organization_id`; unique `(organization_id, slug)`.

- **Slug:** unique per organization, whether the integration is enabled or not. It is not part
  of the token association (that is by id); renaming `name` never affects a token or a
  selector.
- **Slug case:** the format only allows lowercase, so the case-insensitive collation cannot
  make two valid slugs collide unexpectedly.
- **No provider type:** non-SMTP providers are out of scope, so there is no `type` column;
  SMTP connections are the only kind of connection an integration holds.
- **`enabled`:** disabling pauses the integration for every linked token and keeps which
  connection is active, so enabling it again restores it as it was. A new integration starts
  enabled, which is harmless: it has no linked token and no connection yet.
- **The organization is stored here:** it is the only place that says which organization a
  connection belongs to.

## `smtp_connections` (target shape)

An integration has any number of connections (1:N). Field meanings and security rules stay
those of [email/smtp-connections.md](../../email/smtp-connections.md).

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | BIGINT | no | auto | PK |
| `integration_id` | BIGINT | no | | FK → `integrations.id`; indexed, **not** unique; never changes |
| `name`, `host`, `port`, `encryption`, `username`, `password`, `from_address` | | | | Unchanged, see [organizations/data-model/smtp-connections.md](../../organizations/data-model/smtp-connections.md#smtp_connections) |
| `active` | BOOLEAN | no | `false` | At most one active connection per **integration** |
| `active_integration_id` | BIGINT | yes | generated | Generated **stored** column `IF(active, integration_id, NULL)`; never written by the application, never exposed by the API |
| `created_at` | DATETIME | no | now | |
| `updated_at` | DATETIME | no | now, on update | |

Indexes: `integration_id`; unique `active_integration_id`.

**Removed** in the target shape: `organization_id` and `active_organization_id` (with its
unique index). A connection reaches its organization through `integration_id`, and every
organization-scoped query on connections joins `integrations`, so the organization is stored
once and cannot disagree. When each column and index goes is in
[rollout.md](rollout.md#migration-sequence).

**Stored passwords are not re-encrypted.** The associated data of
[email/password-encryption.md](../../email/password-encryption.md#associated-data) keeps the
organization id and the connection id; the organization id is the one of the connection's
integration. A connection never moves between integrations or organizations, so existing
ciphertexts stay valid.

### At most one active connection per integration

The single-active rule is kept and re-scoped from the organization to the integration: an
organization with several integrations can have several active connections, one in each.

- The unique index on `active_integration_id` enforces it in the database: an active row
  carries its `integration_id` there, an inactive row `NULL`, and a unique index allows any
  number of `NULL`s.
- The index is **defense in depth**. The
  [activate endpoint](admin-api.md#post-smtp-connectionsidactivatejson) locks the integration
  row and deactivates the siblings **before** activating the target, so the index is never hit
  in normal operation; a violation is a bug and answers `500 INTERNAL_ERROR`.
- Connections of other integrations are never touched by an activation.
- A new connection still starts inactive, and an update still never writes `active`.
- **Replacing a provider** needs no token change: add a connection to the same integration and
  activate it. Every token linked to that integration switches over; the others are not
  affected.

## `api_token_integrations`

Which integrations each API token may send through (many-to-many).

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `api_token_id` | BIGINT | no | | FK → `api_tokens.id` |
| `integration_id` | BIGINT | no | | FK → `integrations.id`; indexed |

Indexes: primary key `(api_token_id, integration_id)`; `integration_id`.

The composite primary key is an exception to the "every table has an `id`" convention of
[conventions.md](../../organizations/data-model/conventions.md#keys): the pair is the row's
identity. The data-model conventions record it when the table is folded in.

- **By id**, with a real foreign key on both ends.
- **Same organization on both ends.** A foreign key cannot express it: the repository only
  inserts a link when the token and the integration share the same `organization_id`, inside
  the token-creation transaction.
- **Immutable.** Links are written when the token is created (or by the one-time
  [backfill](#backfill)) and are never added or removed afterwards, like the token's scopes.
  The only removal is the deletion of an integration linked to revoked tokens only.
- **A snapshot.** An integration created later is not linked to any existing token, and cannot
  be added to one.
- **No implicit "all integrations".** A token with no candidate has no sending power; no state
  change ever widens it.

## Deletes

Every foreign key above is `ON DELETE RESTRICT`
([conventions.md](../../organizations/data-model/conventions.md#keys)): no row is removed implicitly.

- An integration can be deleted only when **no non-revoked token** is linked to it
  ([admin-api.md](admin-api.md#delete-integrationsidjson)).
- The deletion removes, explicitly and in **one transaction**: the links of revoked tokens to
  it, then its SMTP connections, then the integration.
- API tokens are never hard-deleted (revocation sets `revoked_at`). A revoked token keeps its
  links for display, and shows one integration fewer when one of them is deleted.
- A deleted integration has no link row left, so it can never be a candidate.
- A usable (non-revoked) token therefore never loses a link.

## Backfill

A one-time data migration brings existing rows to the new model without changing behaviour:

1. **one integration per organization**, `name` `Default`, slug `default`, enabled, for
   **every** organization, including those with no SMTP connection;
2. every existing SMTP connection of the organization is moved into it (`integration_id` set),
   **keeping its `active` flag**, which is valid because an organization has at most one active
   connection before the change;
3. every existing API token of the organization, revoked ones included, is linked to it.

It is **idempotent**: running it again creates no second `default` integration and no
duplicate link, and picks up rows that appeared since the previous run. The migration files and
their order are in [rollout.md](rollout.md#migration-sequence).

## Edge cases

- **Slug reuse after deletion:** allowed, since the unique constraint only covers existing
  rows. Only revoked tokens can have been linked to the deleted integration, and none of them
  gains the new one.
- **Integration with no connection, or none active:** valid, never a candidate.
- **Active connection deactivated or deleted:** the integration stops being a candidate until
  another of its connections is activated; other integrations are not affected.
- **Organization with no SMTP connection at backfill:** it still gets its `default`
  integration and its tokens are linked to it, so adding and activating a connection restores
  sending as before.
- **Revoked tokens at backfill:** linked like the others (harmless and uniform); they still
  answer `401` before any resolution.
- **Token existing before the change, integration created later:** the new integration is not
  linked to it.

## Testable rules

The implementation must cover at least:

- the backfill on a database seeded with several organizations, tokens and connections: one
  `default` integration per organization holding all its connections with `active` preserved,
  every token linked to it and sending through the same connection as before; a second run
  duplicates nothing;
- the `active_integration_id` index rejects a second active connection in one integration, and
  allows one active connection in each of several integrations of an organization;
- the unique `(organization_id, slug)`: the same slug in two organizations is accepted, twice
  in one organization is not;
- a link is never inserted when the token and the integration belong to different
  organizations;
- deleting an integration removes the revoked tokens' links and its connections in one
  transaction;
- a password stored before the backfill still decrypts after it.
