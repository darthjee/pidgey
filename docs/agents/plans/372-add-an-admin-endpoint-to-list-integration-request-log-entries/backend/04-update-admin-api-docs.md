# Update the admin API docs

Document the new endpoint the same way every other `pidgey-admin` resource is documented —
#370 set the precedent of the backend agent keeping its own docs up to date alongside the
code, not leaving it to a separate docs pass.

Add a new detail file, `docs/agents/api/endpoints/pidgey-admin/request-logs.md`, following
`integrations.md`'s shape: the route table, the response item table, the request-body
field-rules table, a worked example, and an errors-summary table — the content is already
drafted in the issue's `## Expected Behavior`, just split out into its own doc page the way
every other resource has one.

Update `docs/agents/api/endpoints/pidgey-admin.md`:

- add a row to the "File" table pointing at the new `request-logs.md`;
- add the new route to the "Endpoints" table;
- the "Shared rules" bullet "Lists are ordered by `id` ascending and are **not paginated** in
  v1" needs a parenthetical carving out this endpoint as the one exception (it is paginated,
  ordered by `created_at` descending) — do not delete or silently contradict that bullet,
  since it still holds for every other list in this file.

## Files to Change

- `docs/agents/api/endpoints/pidgey-admin/request-logs.md` (new).
- `docs/agents/api/endpoints/pidgey-admin.md` — the three edits above.
