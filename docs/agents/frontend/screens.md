# Authentication, Routing and Screens

The UI was copied from Citadel and speaks the Citadel auth contract
([api/authentication.md](../api/authentication.md)). Every endpoint it calls, and whether the
call matches the API docs, is listed in [api-compatibility.md](api-compatibility.md).

## Authentication

### Tokens

- **Access token:** the JWT `access_token` cookie, `HttpOnly`, set and cleared by the API
  ([api/authentication/access-token.md](../api/authentication/access-token.md#cookie)). The UI
  never reads it; every request is sent with `credentials: 'same-origin'`, so the browser
  attaches it.
- **Refresh token:** returned in the body of login, register, refresh and the winning device
  poll, kept in `localStorage` under the key `pidgey_refresh_token`, and sent in request
  bodies (`refreshToken`) to refresh, status and logoff
  ([api/authentication/sessions.md](../api/authentication/sessions.md#refresh-token)). Logoff
  clears it even when the request fails.

### On load

`POST /auth/status.json` runs only when a refresh token is stored; with no stored token the UI
shows the logged-out state without a request. The outcomes:

- `loggedIn: true`: logged in, with the `isAdmin` flag (drives the admin link in the header);
- `status: "pending"`: the token is kept, the UI shows "awaiting approval", and the status is
  re-checked on window focus;
- anything else (unknown, revoked or expired token, or a `denied` user): the token is cleared
  and the UI shows the logged-out state.

The same check runs again after login and register, so a new `pending` user lands on
"awaiting approval".

### On `401` and `403`

- **`401`:** refresh once (`POST /auth/refresh.json` with the stored token), then retry the
  original request once. If there is no stored token, the refresh fails, or the retry gets a
  `401` again, the session ends: the token is cleared and the login modal opens in password
  mode. There is never a second refresh for the same request.
- **`403`** on admin screens (a non-admin session): redirect home.
- The UI never relies on `401` for business rules; the API answers `400`, `403`, `409`, `422`
  or `423` for those, and the UI shows the error body's `error.message` (see
  [api/conventions/errors.md](../api/conventions/errors.md)).

### Refresh single flight

Why: the API rotates the refresh token on every refresh and treats a re-presented rotated
token as a replay, which **revokes every session of the user**
([api/authentication/sessions.md](../api/authentication/sessions.md#replay-detection)).
Parallel `401`s that each refresh with the same stored token trigger exactly that.

Rules:

- **Within a tab:** one in-flight refresh promise is shared by every request that got a `401`;
  each of them retries once after it settles.
- **Across tabs:** the refresh runs under a Web Locks API lock (`navigator.locks`). After
  taking the lock, the client re-reads the stored refresh token; when it differs from the one
  that got the `401`, another tab already rotated it, so the client skips the refresh and
  retries with the current cookie.
- **Without `navigator.locks`:** only the in-tab single flight applies.
- A failed shared refresh ends the session for every request waiting on it.

### Refresh token storage

The refresh token sits in `localStorage` and is readable by any script running in the admin
UI. This is kept for v1 (Citadel parity) as a **known limitation**. The frontend must keep
these mitigations:

- render through React escaping only;
- no `dangerouslySetInnerHTML`;
- no third-party scripts loaded at runtime.

Alternatives (an `HttpOnly` refresh cookie, a strict Content-Security-Policy) are listed under
[Pending decisions](#pending-decisions).

## Routing

Hand-written hash router (`#/...`, `frontend/assets/js/utils/routing/HashRouteResolver.js`),
so the web server only needs to serve `index.html`.

| Route | Screen |
| --- | --- |
| `#/` | Home. |
| `#/recover-password?token=` | Reset password: opens the login modal in reset-password mode with the token, then goes back to `#/`. |
| `#/admin/users` | Admin users: list with each user's organization, search, filter by status, approve, deny, recovery link and recovery email (admins only). |
| `#/admin/users/:id/edit` | Admin user edit: username, email, new password (admins only). |
| `#/account/my-account` | My account: edit username, email or password, confirmed with the current password. |
| `#/account/authorization-requests` | Authorization requests: list the caller's open device-login requests, authorize (with the password) or deny. |
| `#/organization` | Organization: show and rename the caller's organization (every logged-in, approved user; see [Organization screen](#organization-screen)). |
| `#/integrations` | Integrations list: enable, disable and delete (every logged-in, approved user; see [Integrations list](#integrations-list)). Page key `integrations`. |
| `#/integrations/new` | New integration: create form (see [Integration create](#integration-create)). Page key `integration-new`. |
| `#/integrations/:id` | Integration detail: rename, enable, disable, delete and its SMTP connections (see [Integration detail](#integration-detail)). Page key `integration`. |
| `#/integrations/:integrationId/smtp-connections/new` | New SMTP connection in that integration (see [SMTP connection form](#smtp-connection-form)). Page key `smtp-connection-new`. |
| `#/smtp-connections/:id/edit` | Edit SMTP connection: edit form; the password is write-only (see [SMTP connection form](#smtp-connection-form)). Page key `smtp-connection-edit`. |
| `#/api-tokens` | API tokens: list the organization's tokens, including revoked ones, and revoke (every logged-in, approved user; see [API tokens screens](#api-tokens-screens)). |
| `#/api-tokens/new` | New API token: create form, with the integrations to link, then the plain token shown **once** (see [API token create](#api-token-create)). |
| `#/request-logs` | Request log: list the organization's integration request log entries, paginated and filterable by integration (every logged-in, approved user; see [Request log screen](#request-log-screen)). Page key `request-logs`. |

- Unknown routes fall back to home. That includes `#/smtp-connections` and
  `#/smtp-connections/new`, removed by #321 with no redirect: the admin UI is internal, so old
  bookmarks do not need to keep working. The edit route kept its path because the connection
  item carries its `integrationId`.
- The header shows links according to the auth state:
  - logged out: Login, Register and Recover (opening the modal);
  - `pending`: none (the "awaiting approval" view owns logout);
  - logged in and approved, in this order: the **Admin Users** link (admins only), the
    **Organization** dropdown, the **My account** dropdown (authorizations, account) and
    Logout.
- The **Organization** dropdown is shown to every logged-in, approved user, not only admins.
  It lists, in this order, **Settings** → `#/organization`, **Integrations** →
  `#/integrations`, **API tokens** → `#/api-tokens` and **Request log** →
  `#/request-logs`.

### Organization screen

Uses `OrganizationClient` (`GET` and `PATCH /organization.json`,
[api/endpoints/pidgey-admin/organization.md](../api/endpoints/pidgey-admin/organization.md)).

- **Load:** fetches the organization and fills the **Organization name** field, with a loading
  state while the call runs and an error message when it fails. A `401` goes through the usual
  refresh / login-modal flow (see [On `401` and `403`](#on-401-and-403)); when the session
  ended, the screen stays idle.
- **Save:** the name, after trimming, must be 1–255 characters; otherwise an inline error is
  shown and no call is made. On success a confirmation is shown and the stored (trimmed) name
  returned by the API is put back into the field. A `400 VALIDATION_FAILED` shows its details
  on the name field; any other error is shown as a submit error.
- `createdAt` and `updatedAt` are not shown.

### Integrations screens

Use `IntegrationsClient` (the seven `/integrations*.json` endpoints: list, create, get, rename,
delete, `enable` and `disable`,
[api/endpoints/pidgey-admin/integrations.md](../api/endpoints/pidgey-admin/integrations.md)).
Every user of the organization has the same access; there is no admin check. In every load, a
`401` goes through the usual refresh / login-modal flow (see [On `401` and `403`](#on-401-and-403));
when the session ended, the screen stays idle.

Sending is decided per integration and per token, so no screen speaks of an organization-wide
active connection. An integration **cannot send** when it is disabled or has no active SMTP
connection (`activeSmtpConnectionId` is `null`).

**Not found:** a load by id (the detail, the new-connection form and the connection edit form)
treats both a `404` (unknown id, or one of another organization) and the `400 BAD_REQUEST` of a
malformed id
([path id parameters](../api/endpoints/pidgey-admin.md#id-path-parameter)) as "not found". The
UI does not validate the id of the route itself.

#### Integrations list

- **Load:** lists the integrations in the API order (id ascending), with a loading state while
  the call runs and an error message when it fails. An empty list shows "No integrations yet.
  Create one to start sending email.". A **New integration** button links to
  `#/integrations/new`.
- **Rows:** `name` (link to `#/integrations/{id}`), `slug`, an **Enabled** / **Disabled**
  badge, a **Cannot send** badge when it cannot send, and **Active connection** ("Yes" or
  "None").
- **Row actions:** **Enable** or **Disable** (see [Enable and disable](#enable-and-disable);
  on success the returned item replaces the row) and **Delete** (see
  [Integration delete](#integration-delete)). Errors are shown as a list error.

#### Integration create

- **Fields:** **Name** and **Slug**. The form states the slug format (1 to 64 characters among
  a–z, 0–9 and -) and that the slug cannot be changed after creation, because clients name the
  integration by it.
- **Client-side rules** (the API stays authoritative): `name`, after trimming, 1–255
  characters; `slug` matches the format. A failing rule shows an inline error and no call is
  made. The trimmed name and the slug are sent, and **Create** is disabled while the call runs.
- **Errors:** `400 VALIDATION_FAILED` details are shown on the field they name (e.g. a slug
  already used in the organization, on the slug field); anything unmatched and any other error
  is shown as a submit error.
- **Success:** goes to the new integration (`#/integrations/{id}`), whose notice says it cannot
  send until a connection is activated. **Cancel** goes back to `#/integrations`.

#### Integration detail

One page, no tabs. The integration and its SMTP connections load **in parallel**.

- **Content, in order:** the name, the read-only slug and the **Enabled** / **Disabled** badge;
  the cannot-send notice; the rename form; the **Enable** / **Disable** and **Delete** buttons;
  the [SMTP connections](#smtp-connections-of-an-integration) section.
- **Load failures:** "not found" shows "Integration not found." with a link to
  `#/integrations`; any other failure shows a load error. The connections section is hidden in
  both cases.
- **Cannot-send notice:** "This integration cannot send.", listing each reason that applies
  (it is disabled; it has no active SMTP connection). It follows the actions of the page,
  including those on the connections, without a reload.
- **Rename:** there is no separate route. The name, after trimming, must be 1–255 characters,
  otherwise an inline error is shown and no call is made. Only the name is sent, never the
  slug. On success the returned item replaces the shown one; `400 VALIDATION_FAILED` details
  are shown on the name field and any other error above the form.
- **Enable / Disable:** on success the returned item replaces the shown one; errors are shown
  above the form.

#### Enable and disable

- **Disable** asks for confirmation first, warning that API tokens linked to the integration
  stop sending through it: a token with no other usable integration gets
  `409 NO_SMTP_CONNECTION`, and a token with another usable one sends through that one.
- **Enable** needs no confirmation. Neither changes which connection is active.

#### Integration delete

Offered on each list row and on the detail page. It asks for confirmation first, saying that the
integration's SMTP connections are deleted with it and that this cannot be undone.

| Answer | From the list | From the detail page |
| --- | --- | --- |
| `204` | The row is removed. | Goes to `#/integrations`. |
| `409 INTEGRATION_IN_USE` | The row stays; `error.message` is shown with guidance: disable the integration, or revoke the API tokens linked to it first. | Stays on the page, with the same message and guidance. |
| `404` | The list is reloaded and shows "This integration no longer exists.". | Goes to `#/integrations?missing=1`, where the list shows the same message. |

Any other error is shown on the screen that started the delete.

### SMTP connections of an integration

Connections are only viewed and created inside their integration; no screen moves one to another
integration. Use `SmtpConnectionsClient` (the eight endpoints: list and create under
`/integrations/:integrationId/smtp-connections.json`; get, update, delete, `activate`,
`deactivate` and `test` under `/smtp-connections/:id`,
[api/endpoints/pidgey-admin/smtp-connections.md](../api/endpoints/pidgey-admin/smtp-connections.md)).

#### SMTP connections list

A section of the [integration detail page](#integration-detail), holding only that integration's
connections.

- **Load:** lists the connections, with a loading state while the call runs and an error
  message when it fails. An empty list shows "No SMTP connections yet. Create one and activate
  it to send through this integration.".
- **Rows:** name (link to `#/smtp-connections/{id}/edit`), `host:port`, encryption,
  `fromAddress`, credentials ("set" when a username is stored or `hasPassword` is true,
  otherwise "none"), and an **Active** badge on the active connection. A **New connection**
  button links to `#/integrations/{integrationId}/smtp-connections/new`.
- **No active connection notice:** shown when none of the integration's connections is active
  (including an empty list): the integration cannot send until one is activated.
- **Row actions** (activating chooses the integration's one active connection; other
  integrations are not affected):
  - **Activate** (hidden on the active row): activates the connection; on success the returned
    item becomes the only active row. It is allowed on a disabled integration, whose notice
    stays. Errors are shown as a list error.
  - **Deactivate** (shown on the active row only): asks for confirmation first, warning that
    this integration stops sending until another of its connections is activated (a token with
    no other usable integration gets `409 NO_SMTP_CONNECTION`). On success the list is
    reloaded. Errors are shown as a list error.
  - **Delete:** asks for confirmation first; for the active connection, with the same warning
    as Deactivate. On success the row is removed; errors are shown as a list error.
  - **Send test email:** opens the test-email modal for that row, whatever the integration's
    state.

#### Test-email modal

- One optional **Recipient** field; when it is left empty, the email goes to the caller's own
  email. A blank value is not sent (`to` is omitted). Its help text says the recipient must be
  the email of a user of the organization.
- The test is synchronous and can take up to the send-flow timeouts: while it runs, the submit
  button is disabled and a "sending…" state is shown.
- Results:
  - success (`201`): a success message with the SMTP server reply (`smtp.code`,
    `smtp.message`);
  - an `SMTP_*` failure (`502` / `503` / `504`): the error message, plus the SMTP server reply
    (`error.smtp` code and message) when present;
  - `400 VALIDATION_FAILED`: its details on the recipient field;
  - `409` send-time failures (`SMTP_INSECURE_CREDENTIALS`, `SMTP_HOST_NOT_ALLOWED`,
    `SMTP_PASSWORD_UNREADABLE`): the error message (`error.message`);
  - `429 TOO_MANY_REQUESTS` (test-email limit): the error message (`error.message`), like the
    other failures. `Retry-After` is ignored in v1;
  - any other error: a generic error in the modal.
- **SMTP reply display:** `smtp.message` and `error.smtp.message` are rendered as **text
  only** (never as HTML) and wrapped (`text-break`), so a long reply never overflows the
  modal. They are never truncated client-side: the server already caps them at 512
  characters (see
  [email/failures.md](../email/failures.md#sanitization-and-length-cap)).
- **Out of scope (v1):** no link from `SMTP_PASSWORD_UNREADABLE` or
  `SMTP_INSECURE_CREDENTIALS` to the edit form; the message alone tells the user what to fix.
- Closing the modal resets its state.

#### SMTP connection form

One form serves `#/integrations/:integrationId/smtp-connections/new` and
`#/smtp-connections/:id/edit`, with the fields **Name**, **Host**, **Port**, **Encryption**
(`none`, `tls`, `ssl`), **Username**, **Password** and **From address**.

- **Create load:** loads the integration first and names it in the heading. When it is
  [not found](#integrations-screens), "Integration not found." is shown with a link to
  `#/integrations` and no form; any other failure shows a load error.
- **Edit load:** fills every field except the password and shows "Password: set" / "not set"
  from `hasPassword`. When the connection is not found (it may have gone with its deleted
  integration, so its integration is unknown), "SMTP connection not found." is shown with a
  link to `#/integrations`; any other failure shows a load error.
- **Write-only password:** the password is never shown, never put back into the form and is
  cleared from the input after a successful save. It is sent only when typed.
- **Client-side rules** (the API stays authoritative; a failing rule shows an inline error and
  no call is made):
  - `name`, `host`, `encryption` and `fromAddress` are required after trimming; `port` is
    required;
  - `port` is an integer from 1 to 65535, sent as a JSON number;
  - `name`, `host`, `username` and `fromAddress` are at most 255 characters after trimming;
    `password` is at most 255 characters and is never trimmed;
  - `fromAddress` is a valid email;
  - username and password must be both set or both empty on the merged state: on create both
    are filled or both empty; on edit a typed username without a password is accepted only when
    a password is stored, and a typed password without a username only when a username is
    stored. The message is shown on the password field.
  - **credentials require encryption:** on the merged state, credentials are only allowed
    with `encryption` `tls` or `ssl`; otherwise the server's message
    `username and password require encryption tls or ssl` is shown inline;
  - **credential redirection (edit only):** when credentials are stored and kept, and
    `host`, `port` or `encryption` differs from the loaded value, a new password must be
    typed or **Remove credentials** used; otherwise the server's message
    `password must be sent again when host, port or encryption changes` is shown on the
    password field.

  These rules mirror the server's
  [field rules](../api/endpoints/pidgey-admin/smtp-connections.md#field-rules) and reuse
  their message texts.
- **Payload:** on create, the trimmed fields and the numeric port, with `username` and
  `password` only when filled. On edit, every non-credential field, `username` when changed and
  `password` only when typed. **Remove credentials** (shown on edit when credentials are
  stored) sends `username: ""` and `password: ""`. `active` is never sent.
- **Errors:** `400 VALIDATION_FAILED` details are shown on the field they name; anything
  unmatched and any other error is shown as a submit error.
- **Success:** create and **Save** go back to the connection's integration
  (`#/integrations/{integrationId}`; on edit, the id comes from the connection item).
  **Remove credentials** stays on the form instead: it shows "SMTP connection saved.", refills
  the fields from the returned item and refreshes "set" / "not set".
- **Cancel** goes back to the same integration.
- The create form states that new connections start inactive and are activated on the
  integration's page.

### API tokens screens

Use `ApiTokensClient` (the three `/api-tokens*.json` endpoints,
[api/endpoints/pidgey-admin/api-tokens.md](../api/endpoints/pidgey-admin/api-tokens.md)) and, on
the create screen, `IntegrationsClient`
([`GET /integrations.json`](../api/endpoints/pidgey-admin/integrations.md)).
Every user of the organization has the same access; there is no admin check. A `401` goes
through the usual refresh / login-modal flow (see [On `401` and `403`](#on-401-and-403)); when
the session ended, the screen stays idle.

#### API tokens list

- **Load:** lists the tokens, with a loading state while the call runs and an error message
  when it fails. An empty list shows "No API tokens yet.". A **New token** button links to
  `#/api-tokens/new`.
- **Rows:** in the API order (id ascending): `name`, `tokenPrefix` (followed by "…"), `scopes`,
  **Integrations** (the names of the linked integrations, in the API order, joined by ", ";
  "—" when there is none; read-only), `createdAt` and `lastUsedAt` ("Never" when `null`), dates
  in the user's locale.
- **Revoked tokens** (`revokedAt` set) stay in the list with a **Revoked** badge and their
  `revokedAt` date, and have no Revoke button.
- **Revoke** (active tokens only): asks for confirmation first ("Revoke this API token? Clients
  using it will stop being able to send immediately. This cannot be undone."). On success the list is reloaded, so
  `revokedAt` comes from the API. A `404` reloads the list and shows "This API token no longer
  exists."; any other error is shown as a list error.

#### API token create

- **Fields:** **Name**, one **Scopes** checkbox per known scope (only `send` exists today and
  it is checked by default) and **Integrations**.
- **Integrations:** a mandatory multi-select (one checkbox per integration, loaded with
  `GET /integrations.json`), each option showing `Name (slug)`.
  - An integration that is disabled or has no active connection is marked "(cannot send now)"
    and can still be selected, since the API accepts it and its state may change.
  - When the organization has exactly one integration it is **preselected**; with two or more,
    none is.
  - The field states: "A token's integrations cannot be changed later. To change them, create a
    new token and revoke this one."
- **Integrations load:** the field shows a spinner while loading and an error message when the
  load fails. With no integration at all it says "An integration is needed before a token can be
  created.". **Create** is disabled while loading, after a failed load, after the session ended
  and when there is no integration.
- **Validation:** the name, after trimming, must be 1–255 characters, and at least one scope and
  one integration must be checked ("Select at least one integration"); otherwise inline errors
  are shown and no call is made. The trimmed name, the scopes and the selected ids
  (`integrationIds`) are sent. A `400 VALIDATION_FAILED` shows its details on the name, scopes
  or integrations field (e.g. when a selected integration no longer exists); any other error
  (or a detail matching no field) is shown as a submit error.
- **One-time token panel:** on success the form is replaced by a panel with a warning ("Copy
  this token now. It cannot be shown again."), the plain `token` in a read-only field, a
  **Copy** button and a **Done** link back to `#/api-tokens`. Copy uses
  `navigator.clipboard.writeText`; when the clipboard is missing (non-secure context) or the
  copy is refused, "Copy failed — select the token and copy it manually" is shown.
- **Never stored:** the plain token lives only in the create screen's component state. It is
  never written to `localStorage`, `sessionStorage`, the URL or a module-level variable, and
  never logged; it is gone once the user leaves the page (Done or any other navigation).

### Request log screen

Uses `RequestLogsClient` (the one `/integration-request-logs/search.json` endpoint,
[api/endpoints/pidgey-admin/request-logs.md](../api/endpoints/pidgey-admin/request-logs.md)).
Every user of the organization has the same access; there is no admin check. A `401` goes
through the usual refresh / login-modal flow (see [On `401` and `403`](#on-401-and-403)); when
the session ended, the screen stays idle. This is the frontend's **first paginated list**, and
sets the pattern (`page`/`perPage`, Previous/Next, a "Page X of Y" indicator) that future
paginated lists are expected to follow; see [api/pending.md](../api/pending.md) for the
still-open pagination decision for the API's other (unpaginated) lists.

- **Load:** fetches one page of the organization's request log entries, newest first, with a
  loading state while the call runs and an error message when it fails.
- **Filter:** a `<select>` above the list, loaded independently from `IntegrationsClient.list()`
  — "All integrations" plus one `Name (slug)` option per integration of the organization,
  regardless of its enabled/cannot-send state. It is hidden entirely while its own load is in
  progress and when that load fails, so a broken or empty filter is never shown. Changing it
  resets the list to page 1.
- **Rows:** Integration (the slug, linking to `#/integrations/{id}`; "Deleted integration" as
  plain text once `integrationId`/`integrationSlug` are both `null`), Recipient (`to`), Status
  (a **Sent** / **Failed** badge, same success/danger styling as the integrations list's
  Enabled/Disabled badge) and Date (`createdAt`, formatted in the user's locale by a private
  `formatDate` helper, same one-line-helper convention as
  [API tokens list](#api-tokens-list)).
- **Empty states:** "No request log entries yet." when there are no rows at all; "No request
  log entries match this filter." when a filter narrows the results to nothing.
- **Pagination:** Previous / Next buttons plus a "Page X of Y (Z entries total)" indicator; no
  page-size selector and no jump-to-page in v1. The controls are hidden entirely when there is
  only one page (or none) to show. A requested page past the last page (e.g. after a filter
  change shrinks the result set) is clamped back to page 1 and refetched automatically, rather
  than showing an out-of-range empty page.

## Login modal

Login, registration and recovery are modal flows over the current screen, not routes. The
modal has these modes:

- **Password login:** username and password.
- **Register:** username, email, password and confirmation. Registration creates the
  organization together with the first user, so the form needs an **"Organization name"**
  field sent as `organizationName`.
- **Recover password:** email; the answer is always "sent".
- **Reset password:** new password and confirmation, with the token from the recovery link.
- **Device login:** username; creates an authorization request, shows a countdown to its
  expiry and polls until it resolves (`approved` logs in; `denied`, `expired` and `logged` end
  the flow).

## Pending decisions

- **Content-Security-Policy:** a strict CSP on `index.html` at `/` (sent by the static-file
  handler) to reduce the XSS exposure of the stored refresh token. Only
  `frame-ancestors 'none'` is already decided
  ([request-handler/static-files.md](../request-handler/static-files.md#response-headers)); the
  rest of the policy is open.
- **`HttpOnly` refresh cookie** instead of `localStorage`; tracked in
  [api/authentication/sessions.md](../api/authentication/sessions.md#pending-decisions).
