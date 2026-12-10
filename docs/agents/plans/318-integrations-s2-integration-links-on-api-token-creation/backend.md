# Backend Plan: Integrations S2: integration links on API token creation

Main plan: [plan.md](plan.md)

## Shared contracts

The backend **produces** every shape in [plan.md § Shared contracts](plan.md#shared-contracts): `GET /integrations.json` and its item, `integrations` on the token item, and `integrationIds` on `POST /api-tokens.json` with the three exact validation messages.

## Steps

- [01 — Backfill re-run migrations](backend/01-backfill-rerun-migrations.md)
- [02 — `integrationIds` validation](backend/02-integration-ids-validation.md)
- [03 — Token creation links the requested integrations](backend/03-token-creation-links.md)
- [04 — `integrations` on the token item](backend/04-token-item-integrations.md)
- [05 — Read-only `GET /integrations.json`](backend/05-get-integrations.md)
- [06 — Remove S1's get-or-create fallback](backend/06-remove-fallback.md)
- [07 — Fold the spec into the as-built docs](backend/07-docs.md)

## CI Checks

- `source`: `composer lint` (CI job: `backend_checks`)
- `source`: `composer db:prepare && composer coverage` (CI job: `backend_tests`; locally `make tests`)

## Notes

- Never edit a merged migration: `0017`–`0019` stay as they are.
- Admin API changes are not bound by the `/v1` additive rule, so `source/openapi/v1.json` is **not** touched. The OpenAPI breaking-change check must stay green.
- The `LogicException` thrown by `ApiTokenRepository::linkIntegration` when nothing was linked must not be relied on for validation: the existence check happens first, under `FOR SHARE`.
