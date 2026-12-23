# Plan: Add an admin endpoint to list integration request log entries

Issue: [372-add-an-admin-endpoint-to-list-integration-request-log-entries.md](../issues/372-add-an-admin-endpoint-to-list-integration-request-log-entries.md)

## Overview

Add `POST /integration-request-logs/search.json`: a paginated, organization-scoped,
filterable list of `integration_request_logs` rows, following the admin API's documented
filtered-search shape (`POST .../search.json`, body-only input, no query strings). This is a
single-agent (backend) issue: a new repository read method, validation rules, a response
payload, a handler, route registration, docs, and tests — no other agent has work here.

See [backend.md](backend.md) for the full plan.
