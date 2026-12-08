# Consistency pass against #311

Re-read the final #311 body (`gh issue view 311`) and check every decision, edge case and testable rule appears in exactly one spec part (or the index), with no contradiction between parts. In particular check the items that changed late in the #311 dialogue:

- deletes are explicit under `ON DELETE RESTRICT` — no "cascade" wording anywhere;
- deleting an integration linked to a non-revoked token answers `409 INTEGRATION_IN_USE`;
- `400 VALIDATION_FAILED` (never `422`) for an empty/unknown/foreign `integrationIds`;
- the organization-level unique index is dropped in S4, the remaining columns in S6;
- the `NO_SMTP_CONNECTION` code is kept and only its message changes.

Also check that every relative link in the new files resolves, that the index's parts table and fold-in map list exactly the five parts, and that `docs/agents/specs.md` has the new row. Hand the result to architect for review against #311.

## Files to Change

- `docs/agents/specs/integrations.md` and `docs/agents/specs/integrations/*.md` — fixes found by the pass, if any.
