# Plan: Integrations S1: schema expand and backfill

Issue: [317-integrations-s1-schema-expand-and-backfill.md](../../issues/317-integrations-s1-schema-expand-and-backfill.md)

## Overview

Expand the schema for integrations (two new tables, a nullable `smtp_connections.integration_id` and the generated `active_integration_id` with its unique index), backfill one `default` integration per organization with its connections and token links, and make registration, SMTP connection creation and API token creation write to the `default` integration. Sending, the admin API, the frontend and the organization-level columns and index are unchanged. Backend only.

See [backend.md](backend.md) for the full plan.
