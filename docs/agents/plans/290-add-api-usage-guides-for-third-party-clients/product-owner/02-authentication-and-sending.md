# Authentication and sending

Write the credential path and the sending operation, from transcripts `01`–`07`, `12`–`20`.

- `authentication.md` per Semantics item 2: the `Surface | Credential | Wrong credential presented` table; login (`01-login`); token creation with the plain token returned once (`02-create-token`); list with a revoked row (`03-list-tokens`); revoke and revoke again, both `204` (`04`, `05`); the `Authorization: Bearer` header; the cookie ignored on `/v1` (`14-cookie-on-v1`) and the Bearer header ignored on admin routes; the `pending` user, lost token and double-revoke edge cases; a `| Scenario | Option |` table for admin UI versus endpoints; token storage rules (`$PIDGEY_TOKEN`, never logged, never in a URL).
- `sending-a-message.md` per Semantics item 3: `| Field | Type | Required | Notes |` for `to`, `subject`, `text`, `html`; request headers table; success `200` (`06`, `07`); 255/256 `subject` as two adjacent examples (`16`, `17`); empty-string body counts as absent (`15`); `413` before validation (`20`); `415` (`19`); `400 BAD_REQUEST` (`18`); `From:` comes from the active connection; no `Origin` for server callers.

## Files to Change
- `docs/guides/pidgey-api/authentication.md` — new.
- `docs/guides/pidgey-api/sending-a-message.md` — new.
