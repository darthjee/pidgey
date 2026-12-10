# Plan: Integrations S4a: integration management API

Issue: [320-integrations-s4a-integration-management-api.md](../../issues/320-integrations-s4a-integration-management-api.md)

## Overview

This plan builds the S4 admin API from [specs/integrations/admin-api.md](../../specs/integrations/admin-api.md) and the decisions recorded in the issue:

- `organization_id` becomes nullable and is no longer written.
- A rollback to S3 loses no data; sending from connections created by this release needs an operator repair (spec rollout.md, Rollback).
- `"slug": null` on `PATCH` counts as "not given".
- Enable and disable always write their log line.
- New `slug` messages are added.

## Context

- S1–S3 are built. Today:
  - `integrations` holds one `default` row per organization.
  - `smtp_connections.integration_id` is nullable and backfilled.
  - `active_integration_id` has a unique index.
  - Sending is token-scoped (`SmtpConnectionRepository::findSendableForToken`).
  - `GET /integrations.json` is read-only (`IntegrationsHandler`).
- Every other connection query still filters on `smtp_connections.organization_id`: the `SmtpConnectionRepository` methods, `SmtpConnectionStateHandler` (organization lock), `SmtpConnectionsHandler` (create in `default`) and `ReencryptSmtpPasswordsCommand` (`listIdsWithPassword`).
- The password associated data needs the organization id. `SmtpConnection::$organizationId` keeps carrying it, now read from `integrations.organization_id` through a join, so the cipher callers do not change.
- Migrations are forward-only, one statement per file, and must be compatible with the live S3 code. The last migration today is `0022`.

## Steps

- [01 — Migrations: nullable `organization_id`, drop the organization index](backend/01-migrations.md)
- [02 — Connection repository scoped through integrations](backend/02-connection-repository.md)
- [03 — Integration repository, rules and messages](backend/03-integration-repository-and-rules.md)
- [04 — Integration routes and handlers](backend/04-integration-handlers.md)
- [05 — Nested connection routes and per-integration activation](backend/05-connection-routes-and-activation.md)
- [06 — Tests](backend/06-tests.md)
- [07 — Docs fold-in](backend/07-docs.md)

## CI Checks

- `source/`: `composer lint` (CI job running `composer lint`), and `composer db:prepare && composer coverage` (CI job running PHPUnit against MySQL). Locally: `docker compose run --rm tests sh -c "composer lint && composer tests"`.

## Notes

- **Same release as #321.** The current frontend uses `GET`/`POST /smtp-connections.json`, which this issue removes. Do not release between the two.
- Plan-time check from the issue: confirm that MySQL accepts `MODIFY organization_id ... NULL` while the stored generated column `active_organization_id` references it. If it refuses, rebuild the generated column in extra single-statement migrations, still S3-compatible.
- S3 per-organization activation in a rolled-back deploy can hit `uq_smtp_connections_active_integration_id` (`500`). This is accepted and documented in step 07, not defended in code.
- Pending decisions about rollback and messages are now decided. Step 07 removes the matching **Pending decision** notes from the spec.
