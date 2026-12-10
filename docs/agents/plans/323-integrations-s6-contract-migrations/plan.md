# Plan: Integrations S6: contract migrations

Issue: [323-integrations-s6-contract-migrations.md](../../issues/323-integrations-s6-contract-migrations.md)

## Overview

Finish the expand/contract cycle of epic #311 on `smtp_connections`. First, re-run the backfills for rows written during the S1–S5 deploy window. Then make `integration_id` `NOT NULL`, and drop `active_organization_id` and `organization_id` (with its foreign key and index). These are schema migrations, tests and docs only: no production code reads or writes the retired columns. All work belongs to the backend agent.

See [backend.md](backend.md) for the full plan.
