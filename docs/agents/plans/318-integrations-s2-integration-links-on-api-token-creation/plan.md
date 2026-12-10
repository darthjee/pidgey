# Plan: Integrations S2: integration links on API token creation

Issue: [318-integrations-s2-integration-links-on-api-token-creation.md](../../issues/318-integrations-s2-integration-links-on-api-token-creation.md)

## Overview

Slice S2 of epic #311. `POST /api-tokens.json` gains a required `integrationIds`: the token is linked to exactly those integrations of the caller's organization, in one transaction. The token item gains a read-only `integrations` field. A read-only `GET /integrations.json` is added. The token create form gets a mandatory integration multi-select, and the token list shows each token's links. The release re-runs the idempotent backfill (migrations `0020`–`0022`) and removes S1's get-or-create fallback. Backend and frontend ship in the same release. Each agent folds its part of the spec into the as-built docs.

## Agents involved

- [backend](backend.md)
- [frontend](frontend.md)

## Shared contracts

All shapes follow [specs/integrations/admin-api.md](../../specs/integrations/admin-api.md). Its examples are the source of the frontend fixtures and are copied byte for byte.

### `GET /integrations.json` (new, read-only, gated like the other organization routes)

`200`, `{ "integrations": [<integration item>, …] }`, the caller's organization only, ordered by `id` ascending, not paginated. An empty list is `[]`.

Integration item:

| Field | Type | Notes |
| --- | --- | --- |
| `id` | integer | |
| `slug` | string | |
| `name` | string | |
| `enabled` | boolean | |
| `activeSmtpConnectionId` | integer \| null | `null` when the integration has no active connection |
| `createdAt`, `updatedAt` | string | ISO 8601 UTC with milliseconds |

`organizationId` is never exposed.

### API token item (list and create)

It gains `integrations`: an array of `{ "id": int, "slug": string, "name": string }`, ordered by integration `id`. Revoked tokens keep and show their links. The array may be empty only for a revoked token whose integrations were all deleted, which cannot happen before S4.

### `POST /api-tokens.json`

Request: `{ "name": string, "scopes": string[], "integrationIds": int[] }`

`400 VALIDATION_FAILED` details for `integrationIds` (exact text):

| Case | Message |
| --- | --- |
| Missing, `null`, or not a JSON list | `integrationIds must be an array` |
| An element that is not a JSON integer | `each value in integrationIds must be an integer` |
| Empty list, or any id (after de-duplication) that is not an integration of the organization | `integrationIds must be a non-empty list of the organization's integrations` |

- The shape messages are reported together with the `name` and `scopes` errors.
- The shared message is checked only when the whole body's shape is valid, and then it is the only detail.
- Every `integrationIds` message starts with `integrationIds` or contains the word `integrationIds`, so the frontend maps any detail matching `\bintegrationIds\b` to the integrations field.
- Disabled integrations, and ones with no active connection, are accepted.
- `201`: the item, now with `integrations`, plus `token`, unchanged otherwise.

## Order

1. Backend first, or both in one PR. The frontend's fixtures come from the spec examples, so the two can be built in parallel.
2. Both must merge in the same release: the frontend always sends `integrationIds`, and the backend requires it.
