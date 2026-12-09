# Integrations (spec)

Spec of a feature **not built yet**. Parent epic: #311 ("Group SMTP connections into
integrations linked to API tokens").

The current behaviour is described as built in
[email/smtp-connections.md](../email/smtp-connections.md),
[api/endpoints/sending.md](../api/endpoints/sending.md),
[api/endpoints/pidgey-admin.md](../api/endpoints/pidgey-admin.md),
[organizations/data-model.md](../organizations/data-model.md) and
[frontend/screens.md](../frontend/screens.md). Where this spec and the as-built docs disagree
on **current** behaviour, the as-built docs win.

## Goal

Today `POST /v1/messages` sends through the organization's single active SMTP connection, so
every API token reaches the same sender. With this feature, **integrations** group SMTP
connections (at most one active per integration), and API tokens are linked to integrations at
creation, immutably. `POST /v1/messages` sends through the first **candidate** integration
among the token's links, or the one named by an optional selector: the credential, not an
organization-wide flag, decides which sender a client reaches. Existing tokens are backfilled
into a per-organization `default` integration, so nothing changes for current clients.

A candidate is an integration linked to the token, of the token's organization, **enabled** and
holding an **active** SMTP connection.

## Parts

| Part | Purpose |
| --- | --- |
| [data-model.md](integrations/data-model.md) | The `integrations` and `api_token_integrations` tables, the changes to `smtp_connections`, the single-active rule per integration, deletion and the backfill. |
| [admin-api.md](integrations/admin-api.md) | Integration endpoints, SMTP connections nested under integrations, `integrationIds` on API token creation, errors and operator log. |
| [sending.md](integrations/sending.md) | Token-scoped send resolution, the no-candidate failure and the request selector (`integration` body field) on `POST /v1/messages`. |
| [frontend.md](integrations/frontend.md) | Integration screens, SMTP connections inside an integration, integration links on API tokens. |
| [rollout.md](integrations/rollout.md) | Backward compatibility, deploy-order constraint, migration sequence and the order of the implementation slices S1–S6. |

## Decisions summary

| Decision | Choice | Rationale |
| --- | --- | --- |
| Integration entity | New `integrations` entity (organization, slug, name, `enabled`) grouping one or more SMTP connections; no provider type | The token screen lists every possible sender without knowing its connections |
| Association | Between the **API token** and integrations, many-to-many **by integration id**, same organization on both ends | The scenario is one client credential per sender; real foreign keys, no dangling links |
| Slug | Unique per organization, `[a-z0-9-]{1,64}`, immutable; only the public name used by the selector | It must never change under a client; the display `name` stays freely editable |
| Token links lifecycle | At least one, chosen at creation (`400 VALIDATION_FAILED` otherwise), immutable afterwards; change = new token + revoke | Matches tokens and scopes today; granting access can never redirect existing selector-less traffic |
| Default integration | None; selector-less requests use the first candidate by integration id | With immutable links, "first by id" cannot be shifted by granting access |
| Single active connection | Kept, re-scoped from the organization to the **integration** | Several integrations can each send; replacing a provider stays an atomic switch |
| Integration on/off | Own `enabled` flag, idempotent per-integration toggle, new integrations start enabled | Pause a sender without losing which connection is active |
| Deleting a linked integration | Refused with `409 INTEGRATION_IN_USE` while any non-revoked token is linked | A usable token never silently loses a link |
| No-candidate failure | `409 NO_SMTP_CONNECTION` kept, new token-centric message, one code for every cause, no detail, no fallback | Additive on `/v1`; falling back would send from a sender the token was not granted |
| Tokens with no candidate | No sending power; never an implicit "all integrations" | No state change may widen a restricted token |
| Backfill | One `default` integration per organization holding all its connections; every existing token linked to it, once, by migration | Current clients keep working as today |
| Request selector | Optional body field `integration` holding the slug; unknown, unlinked or foreign slug answers one identical `422 UNKNOWN_INTEGRATION`; enters the `Idempotency-Key` fingerprint only when present; key scope stays per organization | One body field is validated, documented and typed with the rest of the payload; no oracle; selector-less hashes stay valid |
| Wire compatibility | Additive on `/v1` | `/v1` is additive-only; a breaking change would need `/v2` and a major of both clients |
| Test email | Untouched: any connection of the organization, by id | Diagnostic path, not the client-facing surface |

## Scope

In scope:

- the integration entity, its admin API and screens;
- SMTP connections regrouped under integrations;
- integration links on API token creation;
- token-scoped send resolution and the reworded `NO_SMTP_CONNECTION` message;
- the migration and backfill;
- the request selector: the optional `integration` body field (decided in #313);
- the docs, specs and client fixtures these touch.

It also **resolves two existing Pending decisions**:

- finer-grained scopes per SMTP connection or per sender
  ([api/authentication/api-tokens.md](../api/authentication/api-tokens.md#pending-decisions)):
  restricting a token to some senders is done by integration links, not by scopes, so `send`
  stays the only scope;
- whether `POST /v1/messages` may select a non-active connection explicitly
  ([email/smtp-connections.md](../email/smtp-connections.md#pending-decisions)): no. The
  selector names an integration, and only its active connection is ever used.

Explicitly out of scope:

- provider-specific integrations of any kind: the scope stays generic SMTP;
- per-user or per-role permissions inside the organization: every approved user manages
  integrations and token links, like the rest of the admin surface;
- combining the selector with rate limits, pagination or caching, which stay separate pending
  decisions in [api/pending.md](../api/pending.md);
- finer-grained Bearer scopes and token expiration (expiration stays pending in
  [api/authentication/api-tokens.md](../api/authentication/api-tokens.md#pending-decisions));
- editing a token's links after creation;
- moving an SMTP connection between integrations;
- integration-level settings beyond `slug`, `name` and `enabled` (no per-integration
  `fromAddress` override, quotas or rate limits);
- changes to the test email route, to the send flow, or to any send-time check;
- the request selector's follow-ups: a default selector per token or client, a list of fallback
  integrations, the selector on the SMTP connection test email, and the selector in the Python
  client (follow-up #315, which does not block its first release).

## Alternatives considered

| Alternative | Why it was rejected |
| --- | --- |
| Several active connections per organization plus a per-request selector, no token links | Any token could reach every sender of the organization; a leaked token keeps the full blast radius |
| Finer-grained scopes (`send:<sender>`) on the token | Scopes name capabilities, not resources; it would encode ids in a JSON array of strings, without foreign keys, duplicating what a join table models properly |
| Association stored by slug | No foreign key, dangling links possible; replacement is better served by several connections inside one integration |
| One connection per integration (1:1) with a per-integration activation toggle | Replacing a provider would require a new integration and re-linking every token; the 1:N grouping makes it a single activation |
| An explicit default integration per token or per organization | With immutable links, "first candidate by id" cannot be shifted by granting access, so a default adds state without benefit; a per-organization default reintroduces the global switch |
| Mutable token links | Adding a link could silently redirect selector-less traffic; immutability matches tokens and scopes today |

## Performance and security

- **Send path cost.** Resolution stays **one query**, replacing today's lookup of the
  organization's active connection:
  `api_token_integrations` (primary key `(api_token_id, integration_id)`) → `integrations`
  (`enabled`, `organization_id` = the token's organization, optional `slug`) →
  `smtp_connections` (`active`, served by the unique `active_integration_id` index),
  `ORDER BY integrations.id LIMIT 1`. No extra round-trip, every join indexed; the number of
  links per token is small.
- **Organization isolation, twice.** Links are only inserted when both ends share the
  organization (checked inside the creation transaction), **and** the resolution query filters
  `integrations.organization_id` by the token's organization as read from the database, so a
  corrupt link can never send through another organization's connection.
- **No oracles.** Token creation answers the same `400` message for empty, unknown and foreign
  integration ids; admin `:id` routes keep the uniform `404` for foreign ids; the no-candidate
  answer carries no detail; the selector's answer for a foreign slug must equal the one for a
  non-existent slug. The `422 UNKNOWN_INTEGRATION` answer and the work behind it are identical
  for unknown, unlinked and foreign slugs (lookups limited to the token's own links), and the
  message never echoes the submitted slug.
- **Selector input.** The slug is format-validated (`^[a-z0-9-]{1,64}$`, rejecting a trailing
  newline, which PCRE `$` alone would allow) before use and bound as a query parameter. A
  successful send stays at one query; the extra lookup that tells `422` from `409` exists only on
  the failure path. No new log line or field: the `connectionId` of the existing
  `smtp-send-attempt` line identifies the integration used.
- **Order of checks unchanged.** `401` (token) and `403` (scope) are decided before any
  integration lookup, so resolution can never widen access or change an authentication answer.
- **Smaller blast radius.** A leaked token reaches only its linked integrations, and disabling
  one integration is a per-sender kill switch that does not affect other senders.
- **No mass assignment.** `slug` is rejected on integration `PATCH`; `integrationId` and
  `active` are not writable on SMTP connection `PATCH`; `enabled` changes only through
  enable/disable.
- **Operator log.** One line per write, ids only, like the existing routes
  ([admin-api.md](integrations/admin-api.md#operator-log)). Never a token, hash or password.
- **Access.** The equal access rule is unchanged: every approved user of the organization
  manages its integrations; cross-site writes keep answering `403 FORBIDDEN`.

## Pending decisions

The request selector (#313) is decided: see [sending.md](integrations/sending.md#request-selector).

Smaller open items are marked **Pending decision** where they will be decided:

| Question | File |
| --- | --- |
| Which connection sends system emails, once an organization can have several active connections? | [sending.md > System emails](integrations/sending.md#system-emails) |
| The exact messages of the new validation rules (`slug`, `integrationIds`) | [admin-api.md > Field rules](integrations/admin-api.md#field-rules), [admin-api.md > `POST /api-tokens.json`](integrations/admin-api.md#post-api-tokensjson) |
| Is `"slug": null` on integration `PATCH` rejected? | [admin-api.md > `PATCH`](integrations/admin-api.md#patch-integrationsidjson) |
| Does an idempotent enable/disable repeat write a log line? | [admin-api.md > enable and disable](integrations/admin-api.md#post-integrationsidenablejson-and-disablejson) |
| The final frontend route paths | [frontend.md > Routes and navigation](integrations/frontend.md#routes-and-navigation) |
| Is anything preselected in the token form's integration multi-select? | [frontend.md > API token create](integrations/frontend.md#api-token-create) |
| When does an organization registered after the backfill get its `default` integration? | [rollout.md > S1](integrations/rollout.md#s1--expand-and-backfill) |
| How does S4 create connections while the old `organization_id` column still exists? | [rollout.md > S4](integrations/rollout.md#s4--integration-management) |
| What must a rollback from S4 to S3 preserve? | [rollout.md > Rollback](integrations/rollout.md#rollback) |

## Fold-in map

Each slice updates the as-built docs in its own change set (see
[rollout.md](integrations/rollout.md#slices) for which slice builds what). The table says
where each part ends up.

| Part | Folds into |
| --- | --- |
| [data-model.md](integrations/data-model.md) | [organizations/data-model.md](../organizations/data-model.md) and `organizations/data-model/` (new `integrations.md` and `api-token-integrations.md`; updated [smtp-connections.md](../organizations/data-model/smtp-connections.md) and [api-tokens.md](../organizations/data-model/api-tokens.md)), [email/smtp-connections.md](../email/smtp-connections.md) |
| [admin-api.md](integrations/admin-api.md) | `api/endpoints/pidgey-admin/` (new `integrations.md`; updated [smtp-connections.md](../api/endpoints/pidgey-admin/smtp-connections.md) and [api-tokens.md](../api/endpoints/pidgey-admin/api-tokens.md)), [api/endpoints/pidgey-admin.md](../api/endpoints/pidgey-admin.md) |
| [sending.md](integrations/sending.md) | [api/endpoints/sending.md](../api/endpoints/sending.md), [email/failures.md](../email/failures.md), [email/send-flow.md](../email/send-flow.md), [api/conventions/errors.md](../api/conventions/errors.md), [api/endpoints/openapi.md](../api/endpoints/openapi.md), [api/authentication/api-tokens.md](../api/authentication/api-tokens.md), [clients.md](../clients.md), [clients/nodejs.md](../clients/nodejs.md), [clients/cli.md](../clients/cli.md), the public guides under `docs/guides/`, the OpenAPI document `source/openapi/v1.json`, the [Python client spec](python-client.md) parts under `specs/python-client/` |
| [frontend.md](integrations/frontend.md) | [frontend/screens.md](../frontend/screens.md), [frontend/testing.md](../frontend/testing.md) |
| [rollout.md](integrations/rollout.md) | Nothing permanent: it is deleted with the spec |

Other as-built docs that name the retired rules (one active connection per organization, the
`/smtp-connections.json` list and create routes, the token fields) are updated by the same
slice: among them [overview/terminology.md](../overview/terminology.md),
[organizations/scope.md](../organizations/scope.md),
[organizations/entities.md](../organizations/entities.md),
[frontend/api-compatibility.md](../frontend/api-compatibility.md) and
[frontend/layout.md](../frontend/layout.md). A slice's docs are complete when every affected doc
names the new rule instead of the retired one.

This spec and its row in [specs.md](../specs.md) are **deleted** once every part is folded in
and all slices are merged.

## Conventions

- These files are the contract the implementation slices work from. A decision that changes
  during implementation updates these files first (while they exist), then the as-built docs.
- Examples use `example.com` hosts and placeholder tokens (`pdg_…`) only.
