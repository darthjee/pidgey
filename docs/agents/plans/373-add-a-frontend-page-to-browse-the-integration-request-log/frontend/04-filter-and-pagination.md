# Filter select and pagination controls

Two new, standalone components composed into `RequestLogsHelper.jsx`'s render (Step 03). Neither
has an existing component to reuse: the closest precedent,
`ApiTokenIntegrationsField.jsx`, is a checkbox multi-select that shows its load error inline —
this filter is a single `<select>` that hides itself entirely on load failure, so it is not
reused as-is, only its `IntegrationsClient.list()`-loading pattern is.

- `pages/items/RequestLogFilter.jsx` — on mount, calls `IntegrationsClient.list()` into its own
  `{ integrations, loadError }` state (independent of the log list's own loading state). While
  loading or on `loadError`, renders `null` (no broken/empty filter shown, per the issue).
  Otherwise renders a react-bootstrap `<Form.Select>` with a leading `<option value="">All
  integrations</option>` plus one `<option value={integration.id}>{integration.name}
  ({integration.slug})</option>` per integration (every integration regardless of
  enabled/cannot-send state). `onChange` calls the page's `onFilterChange(value || undefined)`,
  which resets `page` to `1` and re-runs the search (handled in `RequestLogs.jsx`'s effect from
  Step 03).
- `pages/items/RequestLogPagination.jsx` — takes the response's `pagination` object (`page`,
  `totalPages`, `totalCount`) and two callbacks (`onPrevious`, `onNext`). Renders **Previous**
  (disabled when `page <= 1`), **Next** (disabled when `page >= totalPages`), and the text "Page
  {page} of {totalPages} ({totalCount} entries total)". Hidden entirely when `totalPages <= 1`
  (nothing to page through) — matches the empty-state screens elsewhere not showing dead
  controls.

Specs:

- `specs/.../requestLogs/pages/items/RequestLogFilterSpec.js` — loading (renders `null`),
  load error (renders `null`), empty integrations list (still shows "All integrations" alone),
  populated list (option labels and values), `onChange` wiring.
- `specs/.../requestLogs/pages/items/RequestLogPaginationSpec.js` — first page (Previous
  disabled), last page (Next disabled), middle page (both enabled), single-page / empty result
  (not rendered), the displayed text.

## Files to Change

- `frontend/assets/js/components/resources/requestLogs/pages/items/RequestLogFilter.jsx` — new.
- `frontend/assets/js/components/resources/requestLogs/pages/items/RequestLogPagination.jsx` — new.
- Matching spec files under `frontend/specs/assets/js/components/resources/requestLogs/pages/items/` — new.
