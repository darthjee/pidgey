# Resolve per token in the send handler, with new message and fixtures

In `SendMessageHandler`:

- `deliver()` calls `$this->connections->findSendableForToken($token->id, $token->organizationId())` (no slug) instead of `findActiveInOrganization`. A `null` result still throws `ConflictException(NO_SMTP_CONNECTION_MESSAGE, NO_SMTP_CONNECTION_CODE)`, at the same point in the flow (after the `Idempotency-Key` claim, before SMTP), so the key is released and nothing is stored. Check that `AuthenticatedApiToken` exposes the token's database id (it is already used for `SendActor::token($token->id)`).
- `NO_SMTP_CONNECTION_MESSAGE` becomes `'No SMTP connection is available for this API token'`.
- Update the class and method docblocks: "the token's integration" instead of "the organization's active connection".

Test base and existing send tests:

- `SendMessageEndpointTestCase::account()` creates the organization's integration (`Fixtures::integration(organizationId: ..., slug: 'default')`) and links the token to it. `connect()`, `scriptedConnection()` and `mailpitConnection()` put their connection in that integration. Without this, every existing send test answers `409`. Keep the signatures stable where possible, for example by remembering the integration id per organization in the test case or by passing it explicitly.
- `SendMessageHandlerTest`, `SendMessageFailureTest` and `SendMessageIdempotencyTest`: every direct `fixtures->smtpConnection(...)` / `fixtures->apiToken(...)` call that is meant to send gets an integration and a link. The old-message assertion (`The organization has no active SMTP connection`) becomes the new text.

New integration tests (`SendMessageHandlerTest`, or a new `SendMessageResolutionTest` on `SendMessageEndpointTestCase`):

- a token linked only to a non-lowest-id integration of its organization sends through it, and Mailpit shows that connection's `fromAddress`;
- with two linked candidates, the lowest id is used (Mailpit `From`);
- every no-candidate cause answers `409 NO_SMTP_CONNECTION` with the new message, and no `idempotency_keys` answer is stored when the request carried a key. The causes: all linked integrations disabled; none with an active connection; a mix of both; no links at all; and only an unlinked usable integration in the organization;
- a link to another organization's integration is not used (`409`);
- an idempotency replay returns the stored answer after the token's integration was disabled, without resolving again;
- `401`/`403` unchanged: a token without `send` scope still gets `403` even without links, and a token whose organization lost its last approved user still gets `401`;
- `SMTP_INSECURE_CREDENTIALS`, `SMTP_HOST_NOT_ALLOWED` and `SMTP_PASSWORD_UNREADABLE` still answer the same when the connection belongs to an integration other than `default` (one case each, reusing the existing failure-test setup).

## Files to Change

- `source/lib/Http/Handler/SendMessageHandler.php` — resolution call, message constant, docblocks.
- `source/tests/support/SendMessageEndpointTestCase.php` — integration plus link in `account()`; connections placed in it.
- `source/tests/integration/Http/Handler/SendMessageHandlerTest.php` — fixtures, new message, new resolution tests.
- `source/tests/integration/Http/Handler/SendMessageFailureTest.php` — fixtures; send-time failures on a non-`default` integration.
- `source/tests/integration/Http/Handler/SendMessageIdempotencyTest.php` — fixtures; replay-after-state-change and no-store-on-409 tests.
