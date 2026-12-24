# screens.md: document the Request log screen

Update [screens.md](../../frontend/screens.md), matching the existing style used for the
Integrations/API tokens screens.

- **Routing table**: add a row `| `#/request-logs` | Request log: list the organization's
  integration request log entries, paginated and filterable by integration (every logged-in,
  approved user; see [Request log screen](#request-log-screen)). Page key `request-logs`. |`,
  placed after the `#/api-tokens` row.
- **Header bullet list**: the note about the **Organization** dropdown's items ("Settings →
  `#/organization`, Integrations → `#/integrations` and API tokens → `#/api-tokens`") gains
  "and Request log → `#/request-logs`".
- **New `### Request log screen` subsection** (sibling to `### API tokens screens`), covering:
  - Client used (`RequestLogsClient`, the one `/integration-request-logs/search.json`
    endpoint) and that every user of the organization has the same access (no admin check),
    same `401` handling as the other Organization-dropdown screens.
  - **Load**: paginated, newest first; loading state; load error message.
  - **Filter**: a select loaded from `IntegrationsClient.list()`, "All integrations" plus one
    option per integration (every integration regardless of enabled/cannot-send state);
    changing it resets to page 1; hidden entirely if the integrations load fails.
  - **Rows**: Integration (the slug, linking to `#/integrations/{id}`; "Deleted integration"
    plain text once both `integrationId`/`integrationSlug` are `null`), Recipient (`to`),
    Status (**Sent** / **Failed** badge), Date (`createdAt`, user locale).
  - **Empty states**: "No request log entries yet." vs. "No request log entries match this
    filter.".
  - **Pagination**: Previous/Next + "Page X of Y (Z entries total)"; no page-size selector or
    jump-to-page in v1; a `page` past the last page is clamped back to page 1.
  - A short note that this is the frontend's first paginated list and sets the pattern for
    future ones, cross-referencing
    [api/pending.md](../../api/pending.md#pending-decision-pagination).

## Files to Change

- `docs/agents/frontend/screens.md` — routing table row, header bullet update, new `### Request
  log screen` subsection.
