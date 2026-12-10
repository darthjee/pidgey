# Product-owner Plan: Integrations S3: token-scoped send resolution

Main plan: [plan.md](plan.md)

## Shared contracts

- New message: `No SMTP connection is available for this API token` for `409 NO_SMTP_CONNECTION`; code and status unchanged.
- Resolution rule as built: linked to the token, same organization as the token (from its database row), integration enabled, active SMTP connection, lowest integration id; one query; no fallback, no default integration; a replay never resolves again; organization-wide activation unchanged until S4.

## Implementation Steps

### Step 1 — Fold the rule into the as-built docs

Replace the organization-wide lookup with the token-scoped rule and the new message, following the spec's fold-in map (`docs/agents/specs/integrations.md#fold-in-map`) for the sending part:

- `docs/agents/api/endpoints/sending.md` — order of checks (step "integration resolution"), the `From:`/envelope sender being the resolved integration's connection `fromAddress` (line ~43), the failure table row (line ~174) with the new text, the "active connection was deleted" bullet (line ~185) reworded to the no-candidate causes, and the idempotency note on replays (~216);
- `docs/agents/email/send-flow.md` — the send uses the connection resolved from the token;
- `docs/agents/email/failures.md` — `NO_SMTP_CONNECTION` cause: "no linked, enabled integration of the token's organization has an active SMTP connection";
- `docs/agents/api/conventions/errors.md` — the `409` row: "no SMTP connection available for the API token";
- `docs/agents/clients.md`, `docs/agents/clients/nodejs.md` — any wording of the old cause or text (the code is unchanged).

Leave `docs/agents/frontend/screens.md` alone. It names only the code, and the frontend wording moves to S4 (`specs/integrations/frontend.md#wording-to-replace`).

### Step 2 — Update the integrations spec and the public guides

- `docs/agents/specs/integrations/rollout.md`: mark S3 **Built** (#319), as S1 and S2 are. In the slice table, the S3 agents become `backend, nodejs`, and the S3 section notes that the clients only regenerate types. Update the status line at the top ("only S1 and S2 are built") and the matching status in `docs/agents/specs/integrations.md` and `specs/integrations/sending.md` ("not built yet").
- `docs/agents/specs/integrations/sending.md`, "Where the message text changes": the last bullet says client specs and fixtures carry no old text and only the generated Node types change. Note that the Python client spec mentions only the code.
- `docs/guides/pidgey-api/errors.md` — the example body (line ~25), the code table row (~85, cause and fix: "an administrator links the token to an integration with an active connection, or enables it"), and the text at ~15 and ~156;
- `docs/guides/pidgey-nodejs/errors.md` — the lead sentence (~19) and the sample output (~42–44) with the new message.

## Files to Change

- `docs/agents/api/endpoints/sending.md`, `docs/agents/email/send-flow.md`, `docs/agents/email/failures.md`, `docs/agents/api/conventions/errors.md`, `docs/agents/clients.md`, `docs/agents/clients/nodejs.md` — as-built rule and message.
- `docs/agents/specs/integrations.md`, `docs/agents/specs/integrations/rollout.md`, `docs/agents/specs/integrations/sending.md` — S3 built, agents, wording list.
- `docs/guides/pidgey-api/errors.md`, `docs/guides/pidgey-nodejs/errors.md` — public wording.

## CI Checks

- None specific. Keep relative links valid (markdown only).

## Notes

- `docs/guides/` has no named owner among the agents. It is assigned here because it mirrors the as-built `/v1` docs. The architect reviews it.
- Do not delete the integrations spec: S4–S6 remain.
