# Add the repository's paginated search method

`IntegrationRequestLogRepository` currently only has `create()` (written for #371's
write-path hook). Add a second, read, method that powers
`POST /integration-request-logs/search.json`: a paginated, organization-scoped, optionally
`integrationId`-filtered search, ordered by `created_at` descending with `id` descending as a
tiebreaker (see the issue's "Sorting").

Add a new read model, `IntegrationRequestLogOverview`, mirroring
`IntegrationOverview`/`Integration`: an `IntegrationRequestLog` plus the integration's
**current** slug (nullable). The slug is resolved by a `LEFT JOIN integrations` — left, not
inner, because `integration_id` can already be `NULL` (the integration was deleted), and a
still-existing integration's row must not be excluded by the join.

`search()` needs two statements against the same `WHERE`: the paginated
`SELECT ... LIMIT :perPage OFFSET :offset` (returning `IntegrationRequestLogOverview[]`) and a
`SELECT COUNT(*)` (for `pagination.totalCount`). Compute `$offset = ($page - 1) * $perPage` in
the repository — both are already validated positive integers by the time they reach it (see
step 02). `$integrationId === null` means "no filter": omit that `WHERE` clause entirely
rather than comparing a column against `NULL`.

## Files to Change

- `source/lib/Model/IntegrationRequestLogOverview.php` (new) — `final readonly class`
  wrapping an `IntegrationRequestLog` plus `?string $integrationSlug`, with a `fromRow()`
  built from the joined row (mirrors `IntegrationOverview::fromRow()`).
- `source/lib/Repository/IntegrationRequestLogRepository.php` — add
  `search(int $organizationId, ?int $integrationId, int $page, int $perPage): array{logs: list<IntegrationRequestLogOverview>, totalCount: int}`
  (exact method name/return shape is the implementer's call; this is the contract step 03
  relies on). Keep `create()` and its `COLUMNS` constant unchanged.
