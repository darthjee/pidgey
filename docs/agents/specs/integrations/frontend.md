# Integrations: Frontend (spec)

Part of the [integrations spec](../integrations.md) (epic #311). **Built**: the API token
create and list changes (S2, #318) and the integration screens with their SMTP connections (S4b,
#321). As built:
[frontend/screens.md](../../frontend/screens.md#integrations-screens) and
[its API tokens screens](../../frontend/screens.md#api-tokens-screens); where this file and
those disagree, they win. It describes what changed in the admin UI; authentication, routing,
loading and error patterns stay as in [frontend/screens.md](../../frontend/screens.md). The
endpoints are in [admin-api.md](admin-api.md).

Access is unchanged: every logged-in, approved user of the organization has these screens,
with no admin check. As on the other screens, a load shows a loading state and an error message
when it fails, a `401` goes through the usual refresh / login-modal flow, and an unexpected
error of an action is shown on the screen that started it.

## Routes and navigation

| Route | Screen |
| --- | --- |
| `#/integrations` | [Integrations list](#integrations-list). |
| `#/integrations/new` | [New integration](#integration-create). |
| `#/integrations/:id` | [Integration detail](#integration-detail), with its SMTP connections. |
| `#/integrations/:integrationId/smtp-connections/new` | New SMTP connection in that integration. |
| `#/smtp-connections/:id/edit` | Edit SMTP connection (path unchanged). |
| `#/api-tokens`, `#/api-tokens/new` | Existing screens, [extended](#api-token-create). |

- The **Organization** dropdown lists **Integrations** in place of **SMTP connections**.
- The organization-wide SMTP connection list (`#/smtp-connections`) goes away: connections are
  only viewed inside their integration.

**Decided** (#321): the paths above, following the API's shallow nesting. The create form takes
its integration from the route; the edit path is unchanged because the connection item carries
`integrationId`, enough for the way back. `#/smtp-connections` and `#/smtp-connections/new` are
unregistered and fall back to home like any unknown route, with no redirect.

## Integrations list

- **Load:** `GET /integrations.json`, shown in the API order (id ascending). An empty list shows
  an empty-state message.
- **Rows:** `name` (link to the detail), `slug`, whether it is **enabled** or **disabled**, and
  whether it has an active connection (`activeSmtpConnectionId` not `null`). A row that cannot
  send (disabled, or no active connection) says so.
- **Actions:**
  - **New integration** button;
  - **Enable** / **Disable** per row (disable asks for confirmation, see
    [below](#enable-and-disable));
  - **Delete** per row ([Integration delete](#integration-delete)).

## Integration create

- **Fields:** **Name** and **Slug**.
- The form states the slug format (1 to 64 characters among `a`–`z`, `0`–`9` and `-`) and that
  the slug **cannot be changed** after creation, because clients name the integration by it.
- **Client-side rules** (the API stays authoritative): `name`, after trimming, 1–255
  characters; `slug` matches the format. A failing rule shows an inline error and makes no
  call.
- **Errors:** `400 VALIDATION_FAILED` details are shown inline on the field they name (slug
  format, slug already used); anything unmatched, and any other error, is a submit error.
- **Success:** the new integration is enabled and has no connection yet; the screen says it
  cannot send until a connection is added and activated.

## Integration detail

- **Load:** `GET /integrations/:id.json` and its connections
  (`GET /integrations/:integrationId/smtp-connections.json`). A `404` shows "Integration not
  found" with a link back to the list.
- **Rename:** the `name` is editable (trimmed, 1–255 characters); the `slug` is shown
  read-only and never sent. A `400 VALIDATION_FAILED` shows its details on the name field.
- **State notice:** when the integration is disabled, or has no active connection, a clear
  notice says that **this integration cannot send** and why (each reason when both hold).
- **Enable / Disable** and **Delete**, as below.

### Enable and disable

- **Disable** asks for confirmation, warning that tokens linked to the integration stop
  sending through it: a token with no other usable integration gets
  `409 NO_SMTP_CONNECTION`, and a token with another usable one sends through that one.
- **Enable** needs no confirmation. Neither changes which connection is active.
- On success the returned item replaces the shown one.

### SMTP connections of the integration

The connections are managed here: create, edit, delete, send a test email, activate and
deactivate. The rows, the form and the test-email modal behave as in the current
[SMTP connections screens](../../frontend/screens.md#smtp-connections-of-an-integration), with these
differences:

- the list holds only this integration's connections, and **New connection** creates inside it;
- activation is presented as **choosing the integration's one active connection**: on success
  the returned item becomes the only active row of this integration, and other integrations are
  not affected;
- the **no active connection** notice is about this integration (including an empty list);
- the confirmations of **Deactivate** and of deleting the active connection warn that this
  integration stops sending until another of its connections is activated, instead of speaking
  of the organization;
- a connection cannot be moved to another integration: no screen offers it;
- activating a connection of a disabled integration is allowed; the disabled notice stays;
- the test email is available whatever the integration's state;
- after create or save, the user goes back to the integration.

## Integration delete

- Asks for confirmation first, saying that the integration's SMTP connections are deleted with
  it and that this cannot be undone.
- **`204`:** the row is removed (from the detail, back to the list).
- **`409 INTEGRATION_IN_USE`:** nothing changed. The message (`error.message`) is shown with
  guidance: **disable** the integration, or **revoke the API tokens** linked to it first.
- **`404`:** the list is reloaded and says the integration no longer exists.

## API token create

- A **mandatory multi-select** of the organization's integrations, loaded with
  `GET /integrations.json`, next to **Name** and **Scopes**. Each option shows the `name` and
  `slug`.
- Every integration can be selected, including disabled ones and ones with no active
  connection (the API accepts them); the option says it cannot send now.
- The form **cannot be submitted with none** selected: an inline error is shown and no call is
  made. With no integration at all, the form says that one is needed first.
- The selected ids are sent as `integrationIds`.
- A `400 VALIDATION_FAILED` about `integrationIds` (for example when a selected integration was
  deleted meanwhile) is shown on the field.
- The form states that the integrations of a token **cannot be changed later**: to change
  them, create a new token and revoke this one.
- The one-time token panel is unchanged.

**Decided** (#318): when the organization has exactly one integration it is preselected;
otherwise nothing is.

## API token list

- Each row shows the token's linked integrations, **read-only**, from the `integrations` field
  (names, in the API order). A revoked token whose integrations were all deleted shows none.
- No action edits links: there is no token edit screen.
- The revoke confirmation's wording ("integrations using the token stop working") is reworded,
  since "integration" now names the sender and not the client application.

## Wording to replace

Every text that speaks of "the organization's active connection", or says that
`409 NO_SMTP_CONNECTION` follows from the organization having none, is reworded for
integrations: sending is decided per integration and per token.

## Fixtures

The fixtures **copy the admin API examples** of [admin-api.md](admin-api.md) byte for byte
(once folded into the as-built API docs, those are the source), as
[frontend/testing.md](../../frontend/testing.md#api-response-fixtures) requires. The existing
SMTP connection fixtures gain `integrationId`; integrations and API token links get their own
fixtures. A PR that changes an example updates its fixture.

## Testable rules

Jasmine specs cover at least:

- the integrations list, including the empty, disabled and no-active-connection states;
- create: client-side rules, inline `400` details, the slug immutability text;
- rename never sends `slug`;
- enable and disable update the shown state;
- delete: confirmation, `204`, and the `409 INTEGRATION_IN_USE` message with its guidance;
- the connections of an integration: nested list and create calls, activation affecting only
  the shown integration's rows;
- the token form's mandatory multi-select: no call with none selected, `integrationIds` sent,
  the `400` shown on the field;
- the read-only links on the token list.
