# Frontend / API Compatibility

## How it was checked

- **Frontend side:** the clients in `frontend/assets/js/client/` (`ApiClient`,
  `AccountsClient`, `AdminClient`, `OrganizationClient`, `SmtpConnectionsClient`,
  `IntegrationsClient`, `ApiTokensClient`, `AuthStatus`) and the routes in
  `frontend/assets/js/utils/routing/HashRouteResolver.js`. Components never call `fetch`
  directly (see [layout.md](layout.md#client-layer)), so the clients are the full list of calls.
- **API side:** the endpoint docs in [api/endpoints](../api/endpoints.md) and the shared rules
  they link to (conventions, authentication).
- Each row compares the path, the method, the request and response field names, and the status
  handling.
- **Success codes:** the frontend only checks for a 2xx answer (`response.ok`), so `200`, `201`
  and `204` are interchangeable for it. The `Success` column still records the exact code from
  the API docs, so a backend change can be checked against it.
- Status: ✅ when the call matches the API docs; otherwise the mismatch id (M1–M6, as in the issue
  that introduced this file; M7–M9 from #154, closed by #167, see
  [Pidgey admin](#pidgey-admin)) and its follow-up issue. When the frontend is wrong, the API doc
  stays and a frontend follow-up is opened; no API doc was found wrong in this check.

## Auth and session

| Method & path | Client method | Doc | Success | Status |
| --- | --- | --- | --- | --- |
| `POST /auth/register.json` | `AccountsClient.register` | [session.md](../api/endpoints/auth/session.md#post-authregisterjson) | `201` | ✅ (`organizationName` sent; M1, closed by #40). `password_confirmation` is sent and dropped as an unknown field. |
| `POST /auth/login.json` | `AccountsClient.login` | [session.md](../api/endpoints/auth/session.md#post-authloginjson) | `201` | ✅ |
| `POST /auth/refresh.json` | `ApiClient` refresh path (`handleUnauthorized`) and `AccountsClient.refresh` | [session.md](../api/endpoints/auth/session.md#post-authrefreshjson) | `201` | ✅ for the shape (`refreshToken` in, `user` + `refreshToken` out). Single flight is in place (M2, closed by #41). |
| `DELETE /auth/logoff.json` | `AccountsClient.logout` | [session.md](../api/endpoints/auth/session.md#delete-authlogoffjson) | `204` | ✅ (empty body parsed as `{}`; the stored token is cleared even when the call fails) |
| `POST /auth/status.json` | `AccountsClient.status`, through `AuthStatus.refresh` | [session.md](../api/endpoints/auth/session.md#post-authstatusjson) | `201` | ✅ (`loggedIn`, `isAdmin`, `status: "pending"` handled) |

## Account and recovery

| Method & path | Client method | Doc | Success | Status |
| --- | --- | --- | --- | --- |
| `POST /auth/recover.json` | `AccountsClient.recover` | [recovery.md](../api/endpoints/auth/recovery.md#post-authrecoverjson) | `200` | ✅ |
| `POST /auth/reset-password.json` | `AccountsClient.resetPassword` | [recovery.md](../api/endpoints/auth/recovery.md#post-authreset-passwordjson) | `200` | ✅ (`password_confirmation` is sent and dropped as an unknown field; the confirmation check is client-side) |
| `PATCH /auth/account.json` | `AccountsClient.updateAccount` | [account.md](../api/endpoints/auth/account.md#patch-authaccountjson) | `200` | ✅ (`currentPassword` always; `username`, `email`, `newPassword` only when defined) |

## Device authorization

| Method & path | Client method | Doc | Success | Status |
| --- | --- | --- | --- | --- |
| `POST /auth/authorization-requests.json` | `AccountsClient.createAuthorizationRequest` | [requester.md](../api/endpoints/auth/device-authorization/requester.md#post-authauthorization-requestsjson) | `201` | ✅ |
| `POST /auth/authorization-requests/:uuid/poll.json` | `AccountsClient.pollAuthorizationRequest` | [requester.md](../api/endpoints/auth/device-authorization/requester.md#post-authauthorization-requestsuuidpolljson) | `201` | ✅ (`open`, `approved`, `denied`, `expired`, `logged`; the token is stored on `approved`) |
| `POST /auth/authorization-requests/mine.json` | `AccountsClient.listAuthorizationRequests` | [approver.md](../api/endpoints/auth/device-authorization/approver.md#post-authauthorization-requestsminejson) | `201` | ✅ |
| `POST /auth/authorization-requests/:uuid/authorize.json` | `AccountsClient.authorizeAuthorizationRequest` | [approver.md](../api/endpoints/auth/device-authorization/approver.md#post-authauthorization-requestsuuidauthorizejson) | `201` | ✅ |
| `POST /auth/authorization-requests/:uuid/deny.json` | `AccountsClient.denyAuthorizationRequest` | [approver.md](../api/endpoints/auth/device-authorization/approver.md#post-authauthorization-requestsuuiddenyjson) | `201` | ✅ |

## Admin users

The Admin Users list shows the `organizationName` field of the
[admin user item](../api/endpoints/admin-users.md#admin-user-item) in an Organization column,
right after Email. The `organizationId` field is ignored.

| Method & path | Client method | Doc | Success | Status |
| --- | --- | --- | --- | --- |
| `POST /admin/users/search.json` | `AdminClient.searchUsers` | [review.md](../api/endpoints/admin-users/review.md#post-adminuserssearchjson) | `201` | ✅ (`q`, `status` only when defined; `users`, `currentUserId` read) |
| `POST /admin/users/:id/edit.json` | `AdminClient.editUser` | [edit.md](../api/endpoints/admin-users/edit.md#post-adminusersideditjson) | `201` | ✅ |
| `POST /admin/users/:id/approve.json` | `AdminClient.approveUser` | [review.md](../api/endpoints/admin-users/review.md#post-adminusersidapprovejson) | `200` | ✅ |
| `POST /admin/users/:id/deny.json` | `AdminClient.denyUser` | [review.md](../api/endpoints/admin-users/review.md#post-adminusersiddenyjson) | `200` | ✅ |
| `POST /admin/users/:id/recovery-link.json` | `AdminClient.generateRecoveryLink` | [recovery.md](../api/endpoints/admin-users/recovery.md#post-adminusersidrecovery-linkjson) | `201` | ✅ |
| `POST /admin/users/:id/send-recovery-email.json` | `AdminClient.sendRecoveryEmail` | [recovery.md](../api/endpoints/admin-users/recovery.md#post-adminusersidsend-recovery-emailjson) | `201` | ✅ |

## Pidgey admin

The organization endpoints are called by `OrganizationClient` from the Organization screen
(#42), the integration endpoints by `IntegrationsClient` from the integration screens (#321,
see [screens.md](screens.md#integrations-screens)), the SMTP connection endpoints by
`SmtpConnectionsClient` from the
[SMTP connections of an integration](screens.md#smtp-connections-of-an-integration) (#43,
#321), and the API token endpoints by `ApiTokensClient` from the API tokens screens
(#44, see [screens.md](screens.md#api-tokens-screens)), whose create screen also reads the
integrations through `IntegrationsClient` (#318); the request log endpoint by
`RequestLogsClient` from the [Request log screen](screens.md#request-log-screen) (#373), whose
integration filter also reads the integrations through `IntegrationsClient`; `GET` requests go
through `ApiClient.getJson`.

**Integration management (#320, #321):** the API lists and creates SMTP connections under
`/integrations/:integrationId/` and removed `GET` and `POST /smtp-connections.json`; the
frontend calls only the nested routes. Both changes ship in the **same release**.

**SMTP connection rows:** they match the API docs since #167, which closed the mismatches
M7–M9 (deactivate, the two client-side form rules, `429` and wrapping in the test-email
modal), and since #321 for list and create. Their Jasmine specs run on the
[shared fixtures](testing.md#api-response-fixtures) copied from the API docs' example
responses. The run against a real backend is the manual end-to-end check of the
[definition of done](testing.md#smtp-connections-definition-of-done), a pre-merge checklist
run by the owner once #166 (test-email endpoint) is merged.

| Method & path | Client method | Doc | Success | Status |
| --- | --- | --- | --- | --- |
| `GET /organization.json` | `OrganizationClient.get` | [organization.md](../api/endpoints/pidgey-admin/organization.md#get-organizationjson) | `200` | ✅ (`GET` with no body, through `ApiClient.getJson`; `organization.name` read) |
| `PATCH /organization.json` | `OrganizationClient.update` | [organization.md](../api/endpoints/pidgey-admin/organization.md#patch-organizationjson) | `200` | ✅ (only `name` sent; `VALIDATION_FAILED` details shown on the name field) |
| `GET /integrations/:integrationId/smtp-connections.json` | `SmtpConnectionsClient.list` | [smtp-connections.md](../api/endpoints/pidgey-admin/smtp-connections.md#get-integrationsintegrationidsmtp-connectionsjson) | `200` | ✅ (`GET` with no body; `smtpConnections` read) |
| `POST /integrations/:integrationId/smtp-connections.json` | `SmtpConnectionsClient.create` | [smtp-connections.md](../api/endpoints/pidgey-admin/smtp-connections.md#post-integrationsintegrationidsmtp-connectionsjson) | `201` | ✅ (only the accepted fields that are defined; `username` and `password` only when filled; `VALIDATION_FAILED` details mapped to fields) |
| `GET /smtp-connections/:id.json` | `SmtpConnectionsClient.get` | [smtp-connections.md](../api/endpoints/pidgey-admin/smtp-connections.md#get-smtp-connectionsidjson) | `200` | ✅ (`GET` with no body; `404` and the malformed-id `400` shown as "not found"; `integrationId` and `hasPassword` read, no password returned) |
| `PATCH /smtp-connections/:id.json` | `SmtpConnectionsClient.update` | [smtp-connections.md](../api/endpoints/pidgey-admin/smtp-connections.md#patch-smtp-connectionsidjson) | `200` | ✅ (only the accepted fields that are defined; `active` never sent; `password` only when typed; `""` for both credentials to remove them; `VALIDATION_FAILED` details mapped to fields, the two credential messages to the password field; client-side "credentials require encryption" rule on the merged state and credential redirection rule, both with the server's messages) |
| `DELETE /smtp-connections/:id.json` | `SmtpConnectionsClient.remove` | [smtp-connections.md](../api/endpoints/pidgey-admin/smtp-connections.md#delete-smtp-connectionsidjson) | `204` | ✅ (empty body parsed as `{}`) |
| `POST /smtp-connections/:id/activate.json` | `SmtpConnectionsClient.activate` | [smtp-connections.md](../api/endpoints/pidgey-admin/smtp-connections.md#post-smtp-connectionsidactivatejson) | `200` | ✅ (no request body; the returned item marks the active row) |
| `POST /smtp-connections/:id/deactivate.json` | `SmtpConnectionsClient.deactivate` | [smtp-connections.md](../api/endpoints/pidgey-admin/smtp-connections.md#post-smtp-connectionsiddeactivatejson) | `200` | ✅ (no request body; **Deactivate** on the active row only, confirmation first; the list is reloaded) |
| `POST /smtp-connections/:id/test.json` | `SmtpConnectionsClient.test` | [smtp-connections.md](../api/endpoints/pidgey-admin/smtp-connections.md#post-smtp-connectionsidtestjson) | `201` | ✅ (`{ to }` only when a recipient is typed, otherwise `{}`; `smtp.code` / `smtp.message` shown on success; `SMTP_*` failures show `error.smtp` when present; `429 TOO_MANY_REQUESTS` shown as `error.message`, `Retry-After` ignored in v1; `smtp.message` and `error.smtp.message` wrapped with `text-break`; help text says the recipient must be the email of a user of the organization) |
| `GET /integrations.json` | `IntegrationsClient.list` | [integrations.md](../api/endpoints/pidgey-admin/integrations.md#get-integrationsjson) | `200` | ✅ (`GET` with no body; `integrations` read in the API order for the integrations list and the token form; `id`, `slug`, `name`, `enabled` and `activeSmtpConnectionId` used) |
| `POST /integrations.json` | `IntegrationsClient.create` | [integrations.md](../api/endpoints/pidgey-admin/integrations.md#post-integrationsjson) | `201` | ✅ (only `name` (trimmed) and `slug` sent; `VALIDATION_FAILED` details mapped to the name / slug fields) |
| `GET /integrations/:id.json` | `IntegrationsClient.get` | [integrations.md](../api/endpoints/pidgey-admin/integrations.md#get-integrationsidjson) | `200` | ✅ (`GET` with no body; `404` and the malformed-id `400` shown as "not found") |
| `PATCH /integrations/:id.json` | `IntegrationsClient.update` | [integrations.md](../api/endpoints/pidgey-admin/integrations.md#patch-integrationsidjson) | `200` | ✅ (only `name` sent; `VALIDATION_FAILED` details shown on the name field) |
| `DELETE /integrations/:id.json` | `IntegrationsClient.remove` | [integrations.md](../api/endpoints/pidgey-admin/integrations.md#delete-integrationsidjson) | `204` | ✅ (empty body parsed as `{}`; `409 INTEGRATION_IN_USE` shown with guidance; `404` reported as no longer existing) |
| `POST /integrations/:id/enable.json` | `IntegrationsClient.enable` | [integrations.md](../api/endpoints/pidgey-admin/integrations.md#post-integrationsidenablejson-and-disablejson) | `200` | ✅ (no request body; the returned item replaces the shown one) |
| `POST /integrations/:id/disable.json` | `IntegrationsClient.disable` | [integrations.md](../api/endpoints/pidgey-admin/integrations.md#post-integrationsidenablejson-and-disablejson) | `200` | ✅ (no request body; confirmation first; the returned item replaces the shown one) |
| `GET /api-tokens.json` | `ApiTokensClient.list` | [api-tokens.md](../api/endpoints/pidgey-admin/api-tokens.md#get-api-tokensjson) | `200` | ✅ (`GET` with no body; `apiTokens` read in the API order, revoked ones flagged by `revokedAt`; the `integrations` names shown) |
| `POST /api-tokens.json` | `ApiTokensClient.create` | [api-tokens.md](../api/endpoints/pidgey-admin/api-tokens.md#post-api-tokensjson) | `201` | ✅ (only `name` (trimmed), `scopes` and `integrationIds` sent, the last one required by the API; the plain `token` shown once and never stored; `VALIDATION_FAILED` details mapped to the name / scopes / integrations fields) |
| `DELETE /api-tokens/:id.json` | `ApiTokensClient.revoke` | [api-tokens.md](../api/endpoints/pidgey-admin/api-tokens.md#delete-api-tokensidjson) | `204` | ✅ (no request body; empty body parsed as `{}`; the list is reloaded) |
| `POST /integration-request-logs/search.json` | `RequestLogsClient.search` | [request-logs.md](../api/endpoints/pidgey-admin/request-logs.md#post-integration-request-logssearchjson) | `201` | ✅ (`integrationId`, `page`, `perPage` sent only when defined; `requestLogs` and `pagination` read; no admin check) |

## Operational

| Method & path | Client method | Doc | Success | Status |
| --- | --- | --- | --- | --- |
| `GET /health.json` | not called by the frontend | [operational.md](../api/endpoints/operational.md#get-healthjson) | `200` | n/a (probe for infrastructure) |
| `GET /ready.json` | not called by the frontend | [operational.md](../api/endpoints/operational.md#get-readyjson) | `200` / `503` | n/a (probe for infrastructure) |

## Sending

| Method & path | Client method | Doc | Success | Status |
| --- | --- | --- | --- | --- |
| `POST /v1/messages` | not called by the frontend | [sending.md](../api/endpoints/sending.md#post-v1messages) | `200` | n/a (public API for client applications, Bearer token; the test email goes through `POST /smtp-connections/:id/test.json`) |

## Cross-cutting behaviour

| Behaviour | Status |
| --- | --- |
| `401` → refresh once (`POST /auth/refresh.json` with the stored token), retry the original request once; a `401` on the retry, a failed refresh or no stored token ends the session (token cleared, login modal opened) | ✅ |
| Single-flight refresh, within a tab and across tabs (rule in [screens.md](screens.md#refresh-single-flight)) | ✅ (M2, closed by #41) |
| `403` on admin screens → redirect home | ✅ |
| Error body parsing: `error.code`, `error.message`, `error.details` and, on `SMTP_*` failures, `error.smtp` (`{ code, message }`) into `ApiError` (see [api/conventions/errors.md](../api/conventions/errors.md)); falls back to `statusText`, then a generic message | ✅ |
| `204` and empty or non-JSON bodies parsed as `{}` | ✅ |
| camelCase field names (`refreshToken`, `pollToken`, `currentPassword`, `newPassword`, `isAdmin`, `currentUserId`, …) | ✅ (the snake_case `password_confirmation` is dropped by the API as an unknown field) |
| `access_token` cookie sent with `credentials: 'same-origin'`; root-relative `*.json` paths with no `/v1` prefix | ✅ |
| Refresh token in `localStorage` (`pidgey_refresh_token`) | **M3**, kept for v1 as a known limitation (see [screens.md](screens.md#refresh-token-storage)) |
| Dev server proxies `*.json` paths to the backend | ✅ (`'^/.*\\.json$'` regex key next to `/v1`, `changeOrigin: false`; see [development.md](development.md#api-access)) |

## Pending decisions

None.
