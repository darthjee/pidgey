# List screen: page, controller, helper, row, status badge

Mirror the Integrations list's page/controller/helper/row/item-badge split
(`frontend/assets/js/components/resources/integrations/pages/`), under a new
`frontend/assets/js/components/resources/requestLogs/pages/` tree. This step covers the list
itself (columns, empty states, load errors); the filter select and pagination controls are
Step 04, composed into the same page.

- `pages/RequestLogs.jsx` — the page component: `useState` for `{ requestLogs, pagination,
  integrationIdFilter, loading, loadError }`, a `useMemo`'d controller, a mount + filter-change
  effect (`buildLoadEffect`, exported separately for testing, same shape as
  `Integrations.jsx`'s). Re-runs the search when `integrationIdFilter` or `page` changes.
- `pages/controllers/RequestLogsController.js` — `load({ integrationId, page })` calls
  `RequestLogsClient.search({ integrationId, page })`; `undefined` (expired session) does
  nothing further; on success sets `{ requestLogs: response.requestLogs, pagination:
  response.pagination, loading: false }`; on failure sets `{ loading: false, loadError:
  error.message }`. Also exposes clamping: if the requested `page` turns out to be past
  `pagination.totalPages` (and `totalPages > 0`), re-`load` with `page: 1` instead of rendering
  the out-of-range result (per the issue's pagination edge case).
- `pages/helpers/RequestLogsHelper.jsx` — `renderBody` (private): loading → spinner div;
  `loadError` → `alert alert-danger` div; else the filter (Step 04) + the table or an empty
  state. Empty state text: "No request log entries yet." when `integrationIdFilter` is unset,
  "No request log entries match this filter." when it is set and `requestLogs.length === 0`.
  Non-empty: `<Table striped bordered hover>` with columns **Integration**, **Recipient**,
  **Status**, **Date**, one `<RequestLogRow>` per item, plus the pagination controls (Step 04)
  below the table.
- `pages/items/RequestLogRow.jsx` — one `<tr>` per item:
  - Integration cell: `item.integrationId != null ? <a href={`#/integrations/${item.integrationId}`}>{item.integrationSlug}</a> : 'Deleted integration'`.
  - Recipient cell: `item.to`.
  - Status cell: `<RequestLogStatusBadge status={item.status} />`.
  - Date cell: `formatDate(item.createdAt)`, with a private `formatDate` identical to
    `ApiTokenRow.jsx`'s (`new Date(value).toLocaleString()`) — see
    [frontend.md#notes](../frontend.md#notes).
- `pages/items/RequestLogStatusBadge.jsx` — modeled on `IntegrationStateBadge.jsx`: `<span
  className={`badge ${status === 'sent' ? 'bg-success' : 'bg-danger'}`}>{status === 'sent' ?
  'Sent' : 'Failed'}</span>`.

Specs, mirroring the Integrations ones:

- `specs/.../requestLogs/pages/RequestLogsSpec.js`
- `specs/.../requestLogs/pages/controllers/RequestLogsControllerSpec.js` (include the
  page-past-last-page clamp case)
- `specs/.../requestLogs/pages/helpers/RequestLogsHelperSpec.js` (loading, load error, both
  empty-state messages, non-empty table)
- `specs/.../requestLogs/pages/items/RequestLogRowSpec.js` (normal row, deleted-integration row)
- `specs/.../requestLogs/pages/items/RequestLogStatusBadgeSpec.js` (`sent` and `failed`)

## Files to Change

- `frontend/assets/js/components/resources/requestLogs/pages/RequestLogs.jsx` — new.
- `frontend/assets/js/components/resources/requestLogs/pages/controllers/RequestLogsController.js` — new.
- `frontend/assets/js/components/resources/requestLogs/pages/helpers/RequestLogsHelper.jsx` — new.
- `frontend/assets/js/components/resources/requestLogs/pages/items/RequestLogRow.jsx` — new.
- `frontend/assets/js/components/resources/requestLogs/pages/items/RequestLogStatusBadge.jsx` — new.
- Matching spec files under `frontend/specs/assets/js/components/resources/requestLogs/pages/...` — new.
