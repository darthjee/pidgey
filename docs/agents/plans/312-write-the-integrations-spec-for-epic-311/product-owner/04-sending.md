# Sending part

Create `docs/agents/specs/integrations/sending.md`, written like `docs/agents/api/endpoints/sending.md` (order of checks, failures table, edge cases, testable rules), describing only what changes on `POST /v1/messages`.

Contents:

- **Order of checks:** unchanged authentication (`401`) and scope (`403`) first; payload validation; optional `Idempotency-Key`; then **integration resolution** replacing the organization's active connection; then the send. Resolution can never change a `401`/`403`.
- **Resolution:** from the token's linked integrations, keep those of the token's organization (taken from the token's database row, never the request) that are `enabled` and have an active SMTP connection; narrow by the selector when present; pick the lowest integration id; send through its active connection. One indexed query replacing `findActiveInOrganization`. No default integration (and why: links are immutable).
- **No-candidate failure:** `409 NO_SMTP_CONNECTION` — `No SMTP connection is available for this API token`; one code for every cause (all linked integrations disabled, none with an active connection, selector naming a linked integration that is not a candidate); no detail in the body; never a fallback to another integration; still answered after the `Idempotency-Key` claim and storing nothing. Call out that the code and status are unchanged (additive on `/v1`), only the message changes, and list the docs/fixtures whose message text changes (fold-in).
- **Send path unchanged:** `SendFlow` and every send-time check (`SMTP_INSECURE_CREDENTIALS`, `SMTP_HOST_NOT_ALLOWED`, `SMTP_PASSWORD_UNREADABLE`, connection failures) apply identically to the resolved connection.
- **Pending decision — request selector (#313):** carrier, name, idempotency fingerprint, answer for unknown/unlinked/foreign slugs, OpenAPI and client options; with the pinned constraints (names an integration by `slug`; narrows, never bypasses enabled/active; foreign slug answers like a non-existent one; optional and additive).
- **Edge cases:** two candidates and no selector (first by id, never random/last-used/most-recent); a lower-id integration temporarily not a candidate (traffic moves to the next one and returns — documented, no new permission); integration disabled or connection deactivated/deleted during a send (snapshot completes); `Idempotency-Key` replay never re-resolves.
- **Testable rules:** determinism over shuffled rows; organization filter applied even to a corrupt cross-organization link row; every no-candidate cause → `409` with the new message and no stored answer; unchanged send-time codes on a non-default integration.

## Files to Change

- `docs/agents/specs/integrations/sending.md` — new spec part.
