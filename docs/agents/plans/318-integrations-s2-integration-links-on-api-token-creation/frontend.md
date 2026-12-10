# Frontend Plan: Integrations S2: integration links on API token creation

Main plan: [plan.md](plan.md)

## Shared contracts

The frontend **relies on** the backend shapes in [plan.md § Shared contracts](plan.md#shared-contracts):
- `GET /integrations.json` → `{ integrations: [{ id, slug, name, enabled, activeSmtpConnectionId, createdAt, updatedAt }] }`, in id order.
- The token item's `integrations: [{ id, slug, name }]`, in id order.
- `POST /api-tokens.json` with `integrationIds: number[]`.
- `400 VALIDATION_FAILED` details mentioning `integrationIds`. Map any detail matching `\bintegrationIds\b` to the integrations field.

## Steps

- [01 — Integrations client and fixtures](frontend/01-integrations-client-and-fixtures.md)
- [02 — Mandatory integration multi-select on token create](frontend/02-token-create-multi-select.md)
- [03 — Linked integrations on the token list](frontend/03-token-list-integrations.md)
- [04 — Docs](frontend/04-docs.md)

## CI Checks

- `frontend`: `npm run lint` and `npm run coverage` (CI job: `frontend_checks`)

## Notes

- S2 adds **no** integration screens and no **Organization** dropdown change; those are S4. The only consumer of `GET /integrations.json` here is the token form.
- The fixtures must copy the `specs/integrations/admin-api.md` examples byte for byte (`frontend/testing.md#api-response-fixtures`).
