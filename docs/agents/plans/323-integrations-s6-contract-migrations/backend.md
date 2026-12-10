# Backend Plan: Integrations S6: contract migrations

Main plan: [plan.md](plan.md)

## Overview

Six one-statement migrations (`0025`–`0030`), a staged-migration test that seeds window rows on a schema migrated only up to `0024`, updated schema and compatibility tests, removal of every test or fixture use of `smtp_connections.organization_id`, and the as-built docs.

## Context

- S4a (#320) stopped reading and writing `smtp_connections.organization_id` and stopped reading `active_organization_id`. `0023` made `organization_id` nullable and `0024` dropped `uq_smtp_connections_active_organization_id`. `SmtpConnectionRepository` inserts only `integration_id` and scopes every query through `integrations.organization_id`.
- The runner enforces **one SQL statement per file**. One `ALTER TABLE` with several clauses is one statement.
- The integration test database is migrated to the latest version before the suite runs (`composer db:prepare`). Once `0030` exists, a test can no longer seed a "legacy" row (with `organization_id` and without `integration_id`) in that database. Tests that do so today must move or go.
- The `default` integration **can be deleted** under S4 (`integrations.md`: "The `default` integration is deleted like any other"). A blanket re-run of `0020` would bring it back for every organization that deleted it, so `0025` is narrowed (see Notes).
- **Release gating (process, not code):** merge only after the release containing S4a/S4b/S5 is tagged and deployed live.

## Steps

- [01 — Add the migrations](backend/01-migrations.md)
- [02 — Staged-migration test for the re-runs and the contract](backend/02-staged-migration-test.md)
- [03 — Update the schema and previous-release tests](backend/03-schema-tests.md)
- [04 — Remove the legacy column from fixtures and other tests](backend/04-fixtures-and-tests.md)
- [05 — Update the docs](backend/05-docs.md)

## CI Checks

- `source`: `composer lint` (CI job: `backend_checks`)
- `source`: `composer db:prepare && composer coverage` (CI job: `backend_tests`, MySQL as `root`)

## Notes

- **Deviation from the issue's table, `0025`:** it is not a copy of `0020`. It creates the `default` integration only for organizations that have no `default` **and** hold an orphan row: a connection with `integration_id IS NULL`, or a non-revoked token with no link. That fixes every window row without bringing back a `default` that an organization deleted on purpose. `0026` and `0027` are unchanged from the issue. Update the issue body (Migrations table and Edge cases) to match when the PR is opened.
- Because of that narrowing, a `NULL` `integration_id` can't survive `0025`–`0026` unless a write races the migration. `0028` failing (`Invalid use of NULL value`) stays as the backstop: the deploy stops before the swap.
- `IntegrationsBackfillTest` (`0017`–`0022`) seeds legacy rows on the fully migrated database, which becomes impossible. Those migrations have run in every environment that held legacy data. Their behaviour is covered from now on by the staged test's equivalent re-runs, so the file is deleted (step 02).
- `PasswordCipher` associated data already comes from `integrations.organization_id`: no ciphertext changes, and `ReencryptSmtpPasswordsCommand` is unaffected.
- `smtp_connections` is tiny, so the table rebuild from `MODIFY … NOT NULL` and the drops are negligible.
