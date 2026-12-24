# Plan: Add a frontend page to browse the integration request log

Issue: [373-add-a-frontend-page-to-browse-the-integration-request-log.md](../issues/373-add-a-frontend-page-to-browse-the-integration-request-log.md)

## Overview

Add a new admin-UI page, `#/request-logs`, that lists the organization's integration request
log entries (newest first, paginated, filterable by integration) by consuming the already-landed
`POST /integration-request-logs/search.json` endpoint. This is the frontend's first paginated
list, so it also establishes the pattern (Previous/Next + "Page X of Y" indicator) for future
ones. Frontend builds the client, route, nav entry and screen; product-owner documents the new
screen and endpoint/client pairing in the area docs, in the same change set.

## Agents involved

- [frontend](frontend.md)
- [product-owner](product-owner.md)

## Shared contracts

- **Route & page key:** `#/request-logs`, page key `request-logs`. Nav entry: **Request log**,
  in the **Organization** dropdown, directly after **API tokens**. Visible to every logged-in,
  approved user — no admin check (matches the endpoint).
- **Client:** `RequestLogsClient` (`frontend/assets/js/client/RequestLogsClient.js`), one method:
  `search({ integrationId, page, perPage } = {})` → `POST /integration-request-logs/search.json`
  with `pickDefined({ integrationId, page, perPage })` as the body; returns the parsed response
  as-is, `{ requestLogs: [...], pagination: { page, perPage, totalCount, totalPages } }`
  (`undefined` on an expired session, same convention as every other client).
- **Request log item shape** (from
  [api/endpoints/pidgey-admin/request-logs.md](../api/endpoints/pidgey-admin/request-logs.md)):
  `{ id, integrationId, integrationSlug, to, status, createdAt }`, with `integrationId` /
  `integrationSlug` both `null` once the integration has been deleted. `status` is `sent` or
  `failed`. No message content field exists or is ever rendered.
- **Screen behavior product-owner documents verbatim as frontend builds it:**
  - Columns: Integration (slug, linking to `#/integrations/{id}`; "Deleted integration" plain
    text when both id/slug are `null`), Recipient (`to`), Status (badge: `sent` → "Sent"
    success, `failed` → "Failed" danger), Date (`createdAt`, user locale).
  - Filter: a `<select>` above the list, "All integrations" plus `Name (slug)` per
    integration (every integration of the org, regardless of enabled/cannot-send state);
    changing it resets to page 1; hidden entirely if `IntegrationsClient.list()` fails.
  - Pagination: Previous/Next buttons + "Page X of Y (Z entries total)", no page-size
    selector, no jump-to-page; a `page` past the last page is clamped back to 1 and refetched.
  - Empty states: "No request log entries yet." (no rows at all) vs. "No request log entries
    match this filter." (filtered to nothing).
  - `api-compatibility.md` row: `POST /integration-request-logs/search.json` ↔
    `RequestLogsClient.search`, `201`, ✅.

## Notes

- Decided while planning (not spelled out in the issue): dates stay formatted by a small
  private `formatDate` helper duplicated in the new row component, matching the repo's current
  convention (no shared `utils/` date helper exists yet — `ApiTokenRow.jsx` and any future row
  each keep their own copy). Extracting a shared helper would be a drive-by refactor beyond this
  issue's scope.
- The status badge follows the `IntegrationStateBadge.jsx` precedent (a small dedicated,
  root-conditional component) rather than react-bootstrap's `<Badge>` used inline, per the
  issue's "same badge style as the Enabled/Disabled badges elsewhere".
