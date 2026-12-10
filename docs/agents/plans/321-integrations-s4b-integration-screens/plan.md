# Plan: Integrations S4b: integration screens

Issue: [321-integrations-s4b-integration-screens.md](../../issues/321-integrations-s4b-integration-screens.md)

## Overview

This plan builds the admin UI integration screens: list, create, and a detail page that holds rename, enable/disable, delete and the integration's SMTP connections. It moves SMTP connection management inside its integration, through the nested API routes from S4a (#320), and removes the organization-wide SMTP connections page. The frontend agent builds the code and the Jasmine specs. The product-owner folds `specs/integrations/frontend.md` into the as-built area docs in the same change set.

## Agents involved

- [frontend](frontend.md)
- [product-owner](product-owner.md)

## Shared contracts

**Hash routes → page keys** (in `HashRouteResolver`, in this order, before `/organization` and `/`):

| Route | Page key | Screen |
| --- | --- | --- |
| `/integrations/new` | `integration-new` | New integration |
| `/integrations/:integrationId/smtp-connections/new` | `smtp-connection-new` | New SMTP connection in that integration |
| `/integrations/:id` | `integration` | Integration detail, with its SMTP connections |
| `/integrations` | `integrations` | Integrations list |
| `/smtp-connections/:id/edit` | `smtp-connection-edit` | Edit SMTP connection (path unchanged) |

- Removed routes: `/smtp-connections` and `/smtp-connections/new`. They now resolve to `home`.
- **Organization** dropdown: **Settings** → `#/organization`, **Integrations** → `#/integrations`, **API tokens** → `#/api-tokens`. There is no **SMTP connections** item.
- After a connection is created or saved, and on Cancel, the user goes to `#/integrations/:integrationId`. On edit, that id is the loaded item's `integrationId`.
- When an integration is deleted from its detail page (`204`), the user goes to `#/integrations`.

**Clients** (`frontend/assets/js/client/`):

- `IntegrationsClient`:
  - `list()` → `GET /integrations.json` (unchanged);
  - `get(id)` → `GET /integrations/:id.json`;
  - `create({ name, slug })` → `POST /integrations.json`;
  - `update(id, { name })` → `PATCH /integrations/:id.json`, sending **only `name`**;
  - `remove(id)` → `DELETE /integrations/:id.json`;
  - `enable(id)` and `disable(id)` → `POST /integrations/:id/enable.json` and `disable.json`, with no body.
- `SmtpConnectionsClient`:
  - `list(integrationId)` → `GET /integrations/:integrationId/smtp-connections.json`;
  - `create(integrationId, attributes)` → `POST /integrations/:integrationId/smtp-connections.json`;
  - the other methods are unchanged.

Request and response bodies follow `docs/agents/api/endpoints/pidgey-admin/integrations.md` and `smtp-connections.md`. Fixtures copy those examples byte for byte.

**Wording rule:** no text speaks of "the organization's active connection". Sending is decided per integration and per token.
