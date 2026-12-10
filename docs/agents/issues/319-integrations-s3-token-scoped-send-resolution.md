# Issue: Integrations S3: token-scoped send resolution

## Description

Part of epic #311: **integrations** group SMTP connections (at most one active per integration), and API tokens are linked to them at creation, so the token decides which sender a client reaches. Contract: [specs/integrations.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations.md); sending rules: [sending.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/sending.md); order and release constraints: [rollout.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/rollout.md). This is slice S3, after S1 (schema and backfill, #317) and S2 (token links on creation, #318).

## Problem

`POST /v1/messages` still sends through the organization's single active SMTP connection (`SmtpConnectionRepository::findActiveInOrganization`). The links between tokens and integrations created by S1 and S2 are stored but ignored, and S4 cannot allow several active connections per organization while sending resolves per organization.

## Expected Behavior

- `POST /v1/messages` sends through the first candidate by integration id: an integration linked to the token, of the token's organization (read from the token row), enabled, and with an active SMTP connection. One query over indexed joins.
- No candidate: `409 NO_SMTP_CONNECTION` with the message `No SMTP connection is available for this API token`; no fallback, nothing stored for the `Idempotency-Key`.
- Origin check, authentication, scope check, payload validation, idempotency rules, send-time checks and the SMTP connection test email are unchanged. An idempotency replay never resolves again.
- With only `default` integrations (the only state S3 can produce), every token sends through the same connection as today.

## Solution

### Implementation

- **Query location:** a new `SmtpConnectionRepository::findSendableForToken(int $apiTokenId, int $organizationId, ?string $integrationSlug = null): ?SmtpConnection`, returning the resolved connection the send flow already consumes. It is the single query of the spec: `api_token_integrations` (primary key) → `integrations` (`enabled`, `organization_id` = the token's organization from its database row, `slug` only when given) → `smtp_connections` on `active_integration_id`, `ORDER BY integrations.id LIMIT 1`.
- **Selector filter for S5:** the nullable `$integrationSlug` parameter exists and is covered by repository tests, but `SendMessageHandler` always passes `null` in S3. No payload field, validation, fingerprint change, `UNKNOWN_INTEGRATION` code or OpenAPI field here; all of that is S5.
- `SendMessageHandler::deliver` calls the new method instead of `findActiveInOrganization`, and `NO_SMTP_CONNECTION_MESSAGE` becomes `No SMTP connection is available for this API token`.
- `findActiveInOrganization` has no other caller and is removed with its tests. Per-organization activation (`activate`/`deactivate`) is untouched until S4.
- **Alternative rejected:** placing the query on `IntegrationRepository` or `ApiTokenRepository` (it returns an `SmtpConnection` and replaces a method of that repository); a two-step lookup (integration, then connection), which breaks the one-query rule.

### Message text to change

Places that carry the old text (`The organization has no active SMTP connection`) or its paraphrase:

- backend: `source/lib/Http/Handler/SendMessageHandler.php`, `source/tests/integration/Http/Handler/SendMessageHandlerTest.php`;
- OpenAPI: `source/openapi/v1.json` (the `409` description and example), then regenerate `clients/nodejs/types/v1.ts` (`dist/` is not tracked);
- as-built docs: `api/endpoints/sending.md`, `email/failures.md` (cause row), `api/conventions/errors.md` (the `409` row's "no active SMTP connection"), `email/send-flow.md`, `clients.md`, `clients/nodejs.md`, wherever they describe the organization-wide lookup;
- public guides: `docs/guides/pidgey-api/errors.md`, `docs/guides/pidgey-nodejs/errors.md`.

The Node client specs and fixtures assert only the code, not the text, so they need no change; the regenerated types are the only `clients/nodejs` change.

### Out of scope

- Everything of the request selector (S5, see above).
- Integration management and per-integration activation (S4).
- **Frontend wording.** The SMTP connection deactivate/delete confirmations (`SmtpConnectionsController.js`) and `frontend/screens.md` name the code `409 NO_SMTP_CONNECTION` but not the old message text, and with only `default` integrations "sending stops until another connection is activated" stays true in S3. They are reworded by S4 with the integration screens ([frontend.md > Wording to replace](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/frontend.md#wording-to-replace)).
- **Python client spec.** `specs/python-client/*.md` mention only the code `NO_SMTP_CONNECTION`, never the old message text: no change.
- **`pidgey-cli`.** No CLI file, spec or doc carries the old message text: no change, so the CLI agent is not needed.

### Edge cases

- **A token with no link at all** (for example one inserted outside the API): no candidate, `409 NO_SMTP_CONNECTION`. The backfill re-run of S2 links every legacy token, so this is defensive, but it is tested.
- **Connections without `integration_id`:** the S1/S2 backfills and the creation code set it for every row, so a connection with `NULL` is never a candidate (its `active_integration_id` is `NULL`).
- **With only `default` integrations** (the only state S3 can produce), every token resolves to its organization's active connection, so the result equals today's.
- The rest are the spec's [edge cases](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/sending.md#edge-cases) that do not involve the selector.

### Performance and security

- One query over indexed joins (see Implementation); verified in review, no query-count test.
- The organization always comes from the token's database row; the organization filter is applied even though links are only created within one organization.
- The `409` body is fixed text: it never lists integrations or exclusion reasons.
- Resolution runs after authentication and the scope check, so `401` and `403` are unchanged.

### Tests

S3 has no way to create a second integration through the API, so the tests build state straight in the database.

- **Fixtures:** `Fixtures::smtpConnection()` gains an optional `?int $integrationId`, and a new `Fixtures::apiTokenIntegration(int $apiTokenId, int $integrationId)` inserts a link. The existing send tests (`SendMessageHandlerTest`, `SendMessageFailureTest`, `SendMessageIdempotencyTest`) put their connection in an integration and link their token to it, or they would now answer `409`.
- **Repository** (`findSendableForToken`): keeps only linked, same-organization, enabled integrations with an active connection; lowest integration id wins, regardless of link insertion order; a link to another organization's integration is never used; a token without links gives `null`; the slug parameter narrows the candidates and never bypasses the enabled and active filters.
- **Handler / integration:**
  - a token linked to a non-lowest-id integration of its organization sends with that integration's `fromAddress` (Mailpit);
  - every no-candidate cause (all disabled, none active, a mix, no links, only an unlinked usable integration in the organization) answers `409 NO_SMTP_CONNECTION` with the new message and stores no idempotency answer;
  - an idempotency replay returns the stored answer after the links or state changed, without resolving again;
  - `401` and `403` are unchanged, including a token whose organization loses its last approved user;
  - `SMTP_INSECURE_CREDENTIALS`, `SMTP_HOST_NOT_ALLOWED` and `SMTP_PASSWORD_UNREADABLE` behave the same on an integration other than `default`.
- **Clients:** the Node client checks pass against the regenerated types; for a token with a single candidate, the requests are byte-identical to today's (no client code change).
- The selector rows of the spec's testable rules belong to S5.

### Order

After S2. Agents: backend, nodejs (regenerated types only). The CLI agent listed for S3 in the rollout spec is not needed.

### Done when

- The behaviour above is built and tested.
- The affected docs under `docs/agents/` are updated in the same change set, naming the new rule instead of the retired one (see the spec's fold-in map).
- `specs/integrations/rollout.md`: the S3 row of the slice table lists `backend, nodejs` (no `cli`), and S3 is marked built as S1 and S2 are.
- `specs/integrations/sending.md`'s list of places where the message text changes no longer claims client specs and fixtures change.

## Benefits

- The token decides which sender a client reaches, which S4 (several integrations per organization) and S5 (the request selector) build on.
- Organization isolation holds twice: links are created within one organization, and resolution filters by the token's organization.
