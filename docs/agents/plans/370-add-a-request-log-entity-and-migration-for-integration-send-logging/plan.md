# Plan: Add a request-log entity and migration for integration send logging

Issue: [370-add-a-request-log-entity-and-migration-for-integration-send-logging.md](../issues/370-add-a-request-log-entity-and-migration-for-integration-send-logging.md)

## Overview

Adds the persistence layer — a new `integration_request_logs` table, its `Pidgey\Model\IntegrationRequestLog` entity and `Pidgey\Repository\IntegrationRequestLogRepository` — for logging `POST /v1/messages` send attempts made through a valid API token. This is purely additive, backend-only work, with no behavior change to any existing endpoint.

See [backend.md](backend.md) for the full plan.
