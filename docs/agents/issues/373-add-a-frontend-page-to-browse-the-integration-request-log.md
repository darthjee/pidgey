# Issue: Add a frontend page to browse the integration request log

## Description

Part of the epic #369. Depends on the admin listing endpoint's contract (#372 — landed:
`POST /integration-request-logs/search.json`, see
[api/endpoints/pidgey-admin/request-logs.md](../api/endpoints/pidgey-admin/request-logs.md)),
so this issue is unblocked.

Add a new page in the admin UI, under the organization's admin area, listing the integration
request log entries.

## Problem

When an integration fails to deliver, today the only way to investigate is to dig through
server logs — there is no way to see delivery outcomes ("was this email sent? to whom? when?")
from the admin UI itself.

## Expected Behavior

- Lives under the organization's admin area (not nested under each Integration's own page).
- Paginated, ordered by date descending (newest first) — matching the endpoint.
- A filter by integration.
- Shows, per entry: integration, destinatory, status, and timestamp. No message content is
  shown (none is stored).

Follow the existing frontend conventions (React, react-bootstrap) and screen patterns, per
`docs/agents/frontend.md` and `docs/agents/frontend/screens.md`.

## Solution

### Route and navigation

- Route `#/request-logs`, page key `request-logs`, following the plural list-route convention
  (`#/integrations`, `#/api-tokens`).
- A new **Request log** item in the **Organization** dropdown, after **API tokens** — same
  visibility as Organization/Integrations/API tokens (every logged-in, approved user; no admin
  check), matching the endpoint ("no admin check: any approved organization member can call
  it").

### Client layer

- A new `RequestLogsClient` (`frontend/assets/js/client/`), modeled on `IntegrationsClient` /
  `ApiTokensClient`:
  - `search({ integrationId, page, perPage } = {})` → `POST /integration-request-logs/search.json`
    with only the defined keys sent (via `pickDefined`); returns
    `{ requestLogs, pagination }`.
- Add a row for this endpoint/client pair to
  [api-compatibility.md](../frontend/api-compatibility.md).

### List display

- **Columns:** Integration, Recipient, Status, Date.
  - **Integration:** `integrationSlug`, linking to `#/integrations/{integrationId}`; when both
    `integrationId` and `integrationSlug` are `null` (integration since deleted), plain text
    "Deleted integration", not a link.
  - **Recipient:** the `to` field.
  - **Status:** a badge, "Sent" (success) / "Failed" (danger) — same badge style as the
    Enabled/Disabled badges elsewhere.
  - **Date:** `createdAt`, formatted in the user's locale, like `createdAt`/`lastUsedAt` on the
    API tokens list.
- **Empty states:** no entries at all → "No request log entries yet."; a filter that matches
  nothing → "No request log entries match this filter."

### Filter by integration

- A select above the list, options loaded via `IntegrationsClient.list()`: a leading "All
  integrations" plus one option per integration, labeled `Name (slug)` (same label style as
  the API token create screen). Every integration of the organization is listed regardless of
  enabled/disabled or cannot-send state — the filter is over historical log rows, not over
  what can currently send.
- Changing the filter resets to page 1 and re-runs the search.
- If the integrations load fails, the filter is hidden (not shown broken/empty) and the
  unfiltered log list still loads normally.

### Pagination

This is the **first paginated list in the frontend** (see
[api/pending.md](../api/pending.md#pending-decision-pagination)), so it sets the pattern for
later ones:

- **Previous** / **Next** buttons plus a "Page X of Y (Z entries total)" indicator, built from
  the response's `pagination` object (`page`, `totalPages`, `totalCount`). **Previous** is
  disabled on page 1, **Next** on the last page.
- No page-size selector and no jump-to-page input in v1 — `perPage` is left to the endpoint's
  default (20); the client never sends it.
- A `page` that ends up past the last page (e.g. after narrowing the filter while on a later
  page) is clamped back to page 1 and refetched, rather than showing an empty page.

### Edge cases

- Deleted integration's old rows (`integration_id` set to `NULL` server-side): see
  [List display](#list-display) above; such rows never match the integration filter (per the
  endpoint's own rule) and are only visible in the unfiltered list.
- Load failure (list or filter integrations): a standard load error message, same pattern as
  the other admin list screens.
- `401`: the usual refresh / login-modal flow ([screens.md](../frontend/screens.md#on-401-and-403));
  the screen stays idle once the session has ended.

### Testing strategy

- Jasmine specs using shared fixtures, added under
  `frontend/specs/support/fixtures/requestLogs/` (hand-maintained copies of the API docs'
  example responses, kept in sync per the existing
  [sync rule](../frontend/testing.md#api-response-fixtures)):
  - `list.json` — a page of entries, including one row with `integrationId`/`integrationSlug`
    both `null`;
  - `emptyList.json` — an empty page with real pagination metadata.
- A new **Request log definition of done** subsection in
  [frontend/testing.md](../frontend/testing.md), modeled on the Integrations/SMTP ones: on top
  of the general [definition of done](../contributing.md#definition-of-done-for-prs), a manual
  end-to-end check in `make dev-up` — send a couple of test emails through an integration (one
  that succeeds, one that fails), open the Request log page, filter by that integration, and
  page through the results.

### Performance & security

- No admin check, matching the endpoint and the other Organization-dropdown screens.
- No message content is ever rendered — none is stored or returned by the endpoint.
- The filter only ever sends the id of an integration already listed for the organization; all
  other bounds (`page`, `perPage`) stay server-validated, same as every other admin screen.

### Backward compatibility

None — a new page and a new route; no existing behavior changes.

### Out of scope

- The backend endpoint it consumes (separate, already-landed sub-issue, #372).
- A status filter (can be added later if needed).
- A page-size selector, a jump-to-page control, exporting the log, and any bulk action — v1 is
  read-only browsing.

## Benefits

- Lets operators self-serve delivery troubleshooting ("was this email sent? to whom? when?")
  without needing server log access.
- Establishes the frontend's first paginated-list pattern, ready to reuse for future paginated
  admin lists.
