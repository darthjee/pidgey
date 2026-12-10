# Linked integrations on the token list

- `ApiTokenRow` shows the token's `integrations` names, read-only, in API order (for example joined with `, `). Revoked tokens show their links too; a token with none shows an empty cell or a dash.
- Add the matching column header in `ApiTokensHelper`.
- No action edits the links.
- Reword the revoke confirmation message (`REVOKE_CONFIRM_MESSAGE` in `ApiTokensController`). It currently says "integrations using the token stop working", but "integration" now names the sender. New text, for example: `Revoke this token? Clients using it will stop being able to send.`

Specs:
- the row renders its integrations, including for a revoked token;
- the header;
- the new confirmation text.

Use the `apiTokens/list.json` fixture.

## Files to Change
- `frontend/assets/js/components/resources/apiTokens/pages/tokens/ApiTokenRow.jsx` — integrations cell
- `frontend/assets/js/components/resources/apiTokens/pages/helpers/ApiTokensHelper.jsx` — column header
- `frontend/assets/js/components/resources/apiTokens/pages/controllers/ApiTokensController.js` — confirmation wording
- The matching specs under `frontend/specs/assets/js/...`
