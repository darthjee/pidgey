# Backend Plan: Integrations S1: schema expand and backfill

Main plan: [plan.md](plan.md)

## Overview

Additive migrations `0013`–`0019` (schema, then a set-based idempotent backfill), a new `IntegrationRepository` and `Integration` model, the `default` integration created at registration with a get-or-create fallback on SMTP connection and API token creation, the token link written atomically with the token, tests, and the as-built docs fold-in for the data-model part.

## Context

Epic #311, slice S1 ([rollout.md](../../specs/integrations/rollout.md#s1--expand-and-backfill), [data-model.md](../../specs/integrations/data-model.md)). `bin/migrate` runs while the previous release still serves, so every migration must keep the previous code working; migrations are forward-only, one statement per file (an `ALTER TABLE` with several clauses counts as one, as in `0010`). Nothing reads `integration_id` or `api_token_integrations` yet: sending still resolves per organization, and activation still relies on `active_organization_id`.

## Steps

- [01 — Migrations: schema expand and backfill](backend/01-migrations.md)
- [02 — Integration model and repository](backend/02-integration-repository.md)
- [03 — Default integration at registration](backend/03-registration.md)
- [04 — SMTP connections created in the default integration](backend/04-smtp-connection-create.md)
- [05 — API tokens linked to the default integration](backend/05-api-token-create.md)
- [06 — Schema, backfill and compatibility tests](backend/06-migration-tests.md)
- [07 — Docs fold-in](backend/07-docs.md)

## CI Checks

- `source/`: `composer lint` (CI job: `backend_checks`)
- `source/`: `composer db:prepare && composer coverage` (CI job: `backend_tests`)
- Locally: `make tests` runs the backend suite in Docker.

## Notes

- Never edit a merged migration; S2's backfill re-run will be new files copied from `0017`–`0019`, so keep each backfill statement idempotent on its own.
- No `INSERT IGNORE` in the backfill (it would hide foreign key or truncation errors); use `NOT EXISTS` / `WHERE integration_id IS NULL`.
- The fallback (`findOrCreateDefault`) is temporary: S2 removes it after its backfill re-run. Mark it with a comment pointing at #311 / S2.
- Several active connections across integrations of one organization cannot be tested in S1 (the organization-level unique index still applies); that test belongs to S4.
- Stored passwords are not touched: their associated data (organization id, connection id) does not change.
