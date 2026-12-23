# Backend Plan: Add a request-log entity and migration for integration send logging

Main plan: [plan.md](plan.md)

## Overview

Add the `integration_request_logs` table (migration `0031_create_integration_request_logs.sql`), its `Pidgey\Model\IntegrationRequestLog` entity (with a string-backed `IntegrationRequestLogStatus` enum), and `Pidgey\Repository\IntegrationRequestLogRepository` exposing only `create()`. No other repository method is added in this issue: the paginated/filterable finder belongs to #372, and no status-update method is needed anywhere (the send flow is synchronous, so the final status is already known when the row is written).

## Context

- Table design (columns, FKs, indexes, naming) is fully decided in the issue's "Table design" section — follow it exactly, do not re-derive it.
- `integration_id`'s foreign key is `ON DELETE SET NULL` (not the project's usual `RESTRICT`) — this is deliberate, to avoid breaking existing integration deletion once any message has been sent through it. Do not "fix" this to `RESTRICT`.
- The column is `recipient`, not `to` — matches the existing `smtp-send-attempt` monolog field name (`docs/agents/email/send-flow.md#attempt-log`) and avoids `to` as an identifier.
- `created_at` has no companion `updated_at`: a row is written once and never updated.
- Next free migration number is `0031` (last existing file is `0030_drop_smtp_connections_organization_id.sql`).

## Steps

- [01 — Create the migration](backend/01-create-migration.md)
- [02 — Add the entity and status enum](backend/02-add-entity-and-enum.md)
- [03 — Add the repository and wire it into the Container](backend/03-add-repository-and-container-wiring.md)
- [04 — Add schema and repository tests](backend/04-add-tests.md)

## CI Checks

- `source/`: `composer lint` (CI job: `backend_checks`)
- `source/`: `composer coverage` (CI job: `backend_tests`)

## Notes

- Do not implement the write-path hook, the listing endpoint, or the frontend page here — those are #371, #372 and #373.
- Do not touch `docs/agents/email/send-flow.md`'s Pending-decision line — resolving it is explicitly left to #371.
