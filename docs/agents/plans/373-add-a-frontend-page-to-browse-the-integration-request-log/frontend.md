# frontend Plan: Add a frontend page to browse the integration request log

Main plan: [plan.md](plan.md)

## Shared contracts

See [plan.md#shared-contracts](plan.md#shared-contracts) for the full contract. In short: build
`RequestLogsClient.search({ integrationId, page, perPage })` → `POST
/integration-request-logs/search.json`, returning `{ requestLogs, pagination }`; the new
`#/request-logs` route/page key; and the screen behavior (columns, filter, pagination, empty
states) exactly as described there — product-owner's docs follow what gets built here.

## Steps

- [01 — Client layer](frontend/01-client-layer.md)
- [02 — Routing and navigation](frontend/02-routing-and-navigation.md)
- [03 — List screen](frontend/03-list-screen.md)
- [04 — Filter and pagination](frontend/04-filter-and-pagination.md)

## CI Checks

- `frontend`: `docker compose run --rm --no-deps frontend_dev yarn lint` and
  `docker compose run --rm --no-deps frontend_dev yarn coverage` (CI job: `frontend_checks`)

## Notes

- No shared `LoadingState`/`ErrorAlert` component exists anywhere in `frontend/assets/js/` —
  every screen rolls its own inline `spinner-border` div and `alert alert-danger` div. Follow
  that convention rather than introducing a new shared component.
- This is the first paginated list in the frontend; there is no existing pagination
  component/controller logic to reuse (confirmed: nothing under `assets/js/` matches
  "pagination"/"Previous"/"Next"). Step 04 designs it from scratch.
- Dates: no shared formatting helper exists (`ApiTokenRow.jsx` keeps a private
  `formatDate(value) { return new Date(value).toLocaleString(); }`). Duplicate the same
  one-line helper in the new row component rather than extracting a shared util — see
  [plan.md#notes](plan.md#notes).
