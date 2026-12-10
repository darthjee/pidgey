# Plan: Integrations S3: token-scoped send resolution

Issue: [319-integrations-s3-token-scoped-send-resolution.md](../../issues/319-integrations-s3-token-scoped-send-resolution.md)

## Overview

`POST /v1/messages` stops sending through the organization's single active SMTP connection and resolves the connection from the API token's linked integrations instead. The new rule is: linked to the token, same organization as the token, integration enabled, active connection, lowest integration id wins. It runs as one indexed query. With no candidate the answer is still `409 NO_SMTP_CONNECTION`, with the new message `No SMTP connection is available for this API token`. The backend builds the resolution and changes the message (code, tests, OpenAPI). `nodejs` regenerates the committed types. `product-owner` updates the as-built docs, the integrations spec and the public guides.

## Agents involved

- [backend](backend.md)
- [nodejs](nodejs.md)
- [product-owner](product-owner.md)

## Shared contracts

- **Message text.** `NO_SMTP_CONNECTION` (`409`) now carries `No SMTP connection is available for this API token`, replacing `The organization has no active SMTP connection`. Code and status are unchanged.
- **OpenAPI** (`source/openapi/v1.json`, `409` response of `POST /v1/messages`):
  - the description's parenthetical `(the organization has no active SMTP connection)` becomes `(no SMTP connection is available for this API token)`;
  - the example `message` becomes `No SMTP connection is available for this API token`.
  - No schema, enum or type shape changes, so the additive-only check passes.
- **Generated types.** `clients/nodejs/types/v1.ts` is regenerated from that document (`yarn generate:types`); only JSDoc text changes. The `clients_checks` CI job fails on a dirty working tree, so the regenerated file must be committed.
- **Resolution rule** (for the docs): integrations linked to the token through `api_token_integrations`, with `integrations.organization_id` equal to the token's organization from its database row, `enabled = TRUE`, and an active connection (`smtp_connections.active_integration_id = integrations.id`), ordered by `integrations.id`, first row. No fallback, no default integration. Organization-wide activation (`activate`/`deactivate`) is unchanged in S3.
- Order: backend first (OpenAPI change), then nodejs (types). product-owner can run in parallel with both.
