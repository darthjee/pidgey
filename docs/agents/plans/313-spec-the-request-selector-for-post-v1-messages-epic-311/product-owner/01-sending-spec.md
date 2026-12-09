# Request selector in the sending spec
Rewrite the selector-related parts of `specs/integrations/sending.md` as decided, removing every `**Pending decision** (#313)`.

- **Order of checks / Resolution:** state that the selector is validated with the payload (step 4) and applied as the existing "keep: the integration named by the selector" filter at step 6.
- **No-candidate failure table:** replace the pending row with a pointer to the new `422 UNKNOWN_INTEGRATION` answer; keep the `409` row for a linked but unusable integration.
- **Idempotency-Key:** replace both pending bullets: the selector enters the fingerprint only when present (append `integration` after `to`, `subject`, `text`, `html`; a selector-less hash is unchanged), with the replay table of the issue; the key scope stays per organization (rationale from the issue).
- **Request selector section:** replace the open and pinned lists with the decisions: carrier and name; the `UNKNOWN_INTEGRATION` envelope and rules (order, nothing stored, key released, no fallback, no retry, one extra lookup on the failure path only, no oracle); the edge-case table; the silently-ignored-selector note; the OpenAPI, `pidgey-client` and `pidgey-cli` decisions and the minor releases; rejected alternatives.
- **Where the text changes:** add a list for S5 of the as-built docs, guides and generated types to update (`api/endpoints/sending.md`, `api/conventions/errors.md`, `api/endpoints/openapi.md`, `email/send-flow.md`, `clients/nodejs.md`, `clients/cli.md`, `docs/guides/`, `source/openapi/v1.json`).
- **Edge cases and Testable rules:** add the edge-case rows and the testing rules from the issue; remove the sentence "No implementation that depends on the selector starts before #313 is closed."

## Files to Change
- `docs/agents/specs/integrations/sending.md` — the decisions above.
