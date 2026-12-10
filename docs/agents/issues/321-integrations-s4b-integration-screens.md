# Issue: Integrations S4b: integration screens

## Description

Part of epic #311: **integrations** group SMTP connections (at most one active per integration), and API tokens are linked to them at creation, so the token decides which sender a client reaches. Contract: [specs/integrations.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations.md); order and release constraints: [rollout.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/rollout.md).

This issue builds the admin UI half of S4: the integration screens, with the SMTP connections managed inside their integration. The full screen behaviour is in [frontend.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/frontend.md). This issue records the decisions that spec left open or implicit.

**Order:** after S4a (#320, built), and released together with it. **Agents:** frontend.

## Problem

- S4a removed `GET` and `POST /smtp-connections.json`. On `main`, the admin UI's SMTP connections list and create form now get a `404`, and nothing may be released until this issue ships.
- The admin UI has no way to manage integrations. Since S2, an API token needs at least one integration, and an integration can only send through an active connection of its own.
- The spec left the final frontend route paths open.

## Expected Behavior

- The **Organization** dropdown offers **Integrations**. From there a user can:
  - list, create, rename, enable/disable and delete integrations;
  - manage each integration's SMTP connections inside it: create, edit, delete, activate/deactivate, send a test email.
- Every screen behaves as described in the frontend spec, using the routes below.
- No screen calls the removed organization-wide endpoints.
- Every affected doc under `docs/agents/` is updated in the same change set, naming the new rule instead of the retired one (see the spec's fold-in map).

### Testing strategy

- **Jasmine:** at least every rule in the spec's "Testable rules", plus:
  - `HashRouteResolver`: each new route resolves to its page key, `/integrations/new` and the nested create route aren't captured by `/integrations/:id`, and the removed `/smtp-connections` routes resolve to `home`;
  - `HeaderHelper`: shows the **Integrations** item and no **SMTP connections** item;
  - `IntegrationsClient` and `SmtpConnectionsClient`: the path and verb of each method;
  - the not-found states above (detail, nested create, connection edit), and the redirect targets after create, save, cancel and delete.
- **Fixtures** are copied byte for byte from the admin API examples:
  - the existing SMTP connection fixtures gain `integrationId`;
  - new integration fixtures (item, list, empty list, disabled, no active connection, `409 INTEGRATION_IN_USE`, `400` slug errors).
- **Manual check** before the pull request (PR), against the dev stack: create an integration, add two connections, activate one then the other, disable and enable the integration, try to delete it with a linked token (`409`), then revoke the token and delete it.

## Solution

### Route paths (closes the open decision)

Frontend routes follow the API's shallow nesting:

| Route | Screen |
| --- | --- |
| `#/integrations` | Integrations list |
| `#/integrations/new` | New integration |
| `#/integrations/:id` | Integration detail (rename, state, enable/disable, delete, and its SMTP connections) |
| `#/integrations/:integrationId/smtp-connections/new` | New SMTP connection inside that integration |
| `#/smtp-connections/:id/edit` | Edit SMTP connection: **path unchanged**. The connection item carries `integrationId`, which is enough for the back link and the redirect after saving |

- In `HashRouteResolver`, `/integrations/new` and `/integrations/:integrationId/smtp-connections/new` go **before** `/integrations/:id`. The first match wins.
- There is no separate rename route: the name is edited on the detail page.
- In the **Organization** dropdown, **Integrations** (`#/integrations`) replaces **SMTP connections**.

### Old routes

- `#/smtp-connections` and `#/smtp-connections/new` are **unregistered**. Like any unknown route they fall back to the home page, so no redirect code is added. The admin UI is internal, and old bookmarks don't need to keep working.
- `#/smtp-connections/:id/edit` stays (see above).

### Scope

**One issue, not split.** It belongs to a single agent (frontend), and the release is blocked until all of it ships (`main` already lacks `GET`/`POST /smtp-connections.json` since S4a). Splitting it would add coordination without unblocking anything.

In scope:
- the integration screens;
- moving the SMTP connection list and create form into the integration;
- `SmtpConnectionsClient` list and create taking an `integrationId`;
- a full `IntegrationsClient` (today it only lists): `get`, `create`, `update` (name only), `delete`, `enable`, `disable`;
- the wording sweep;
- the docs fold-in.

Out of scope:
- backend changes (S4a is done);
- moving a connection to another integration;
- editing a token's links;
- `pidgey-client` and `pidgey-cli` (no release needed for S1–S4);
- the API token screens, already built in S2. Their revoke wording is already updated.

### Integration detail layout and reuse

- **One page, no tabs:**
  1. a header with the name, the read-only slug and an enabled/disabled badge;
  2. the "cannot send" notice, listing each reason that applies;
  3. an inline rename form;
  4. the **Enable**/**Disable** and **Delete** buttons;
  5. an **SMTP connections** section with the integration's connection table and a **New connection** button.
- The integration and its connections load **in parallel**.
- **Reuse, don't duplicate:**
  - the standalone `SmtpConnections` page goes away;
  - its table, controller, row buttons and test modal become a section component that takes the `integrationId`;
  - `SmtpConnectionsController.load` calls the nested list;
  - the activate, deactivate and delete confirmations are reworded per integration;
  - `NoActiveConnectionNotice` speaks of "this integration".
- **Connection form:**
  - `SmtpConnectionForm` stays shared between create and edit;
  - create reads `integrationId` from the route and posts to the nested endpoint;
  - after create or save, and on Cancel, the user goes to `#/integrations/:integrationId`. On edit, that id comes from the loaded item.
- An action that changes the integration (rename, enable/disable) replaces the shown item with the one returned. Activating a connection updates only this integration's rows (`active` false on its siblings, true on the returned item) and refreshes the integration's `activeSmtpConnectionId`, so the notice updates without a reload.

### Edge cases

- **Stale or foreign integration id** on `#/integrations/:id` or on `…/smtp-connections/new`:
  - the API answers `404` because of organization isolation;
  - the page shows "Integration not found" with a link to `#/integrations`;
  - the create form loads the integration first (it also shows the integration's name in the heading) and shows no form on `404`.
- **Connection edit** of a connection that no longer exists, or that went with its deleted integration: "SMTP connection not found", with a link to `#/integrations`. The integration id isn't known in that case.
- **Delete from the detail page:**
  - `204` goes back to `#/integrations`;
  - `409 INTEGRATION_IN_USE` stays on the detail page with the message and its guidance (disable it, or revoke its tokens);
  - `404` goes to the list, which reloads and says the integration no longer exists.
- **Create integration** with a slug already taken: shown inline on the slug field, from the `400` details.
- **Non-numeric `:id`** in the hash: passed through as-is. The API answers `400 BAD_REQUEST` ([path id parameters](../api/endpoints/pidgey-admin.md#id-path-parameter)), which the UI treats as not found, as above, so the client does no extra validation.
- Activating a connection of a disabled integration, and the test email on any integration state, are allowed (as in the spec). The disabled notice stays.

### Backward compatibility and docs fold-in

- Removed:
  - the `smtp-connections` page key and its route;
  - the **SMTP connections** header item;
  - `SmtpConnectionsClient`'s organization-wide `list()` and `create()`, replaced by their nested versions.
- Every specification test (spec) that relied on these is updated in the same change set.
- **Wording sweep:** every text that says the organization's active connection, or that ties `409 NO_SMTP_CONNECTION` to the organization, is reworded per integration.
- **Docs updated in the same change set:**
  - `docs/agents/frontend/screens.md`: route table, navigation, the SMTP connections section rewritten as part of a new integrations section, and the "#321 pending" note removed;
  - `specs/integrations/frontend.md` marked built, with the route decision recorded;
  - `specs/integrations/rollout.md`: S4b built;
  - any `docs/agents/` text the spec's fold-in map names.

### Performance and security

- **Performance:** nothing notable. The detail page makes two small `GET`s, in parallel. Lists aren't paginated, as in the API.
- **Security:** no new attack surface.
  - Access stays "any logged-in, approved user of the organization". Isolation is enforced server-side (a foreign id gets `404`).
  - `name`, `slug` and SMTP replies are rendered as React text (no `dangerouslySetInnerHTML`).
  - The `slug` is never sent on rename.
  - The connection password stays write-only, as today.

## Benefits

- Unblocks the release that carries S1–S4.
- Users can run several senders per organization, one per integration, and choose them through tokens.
- Reusing the SMTP connection components avoids a second copy of the connection UI.
