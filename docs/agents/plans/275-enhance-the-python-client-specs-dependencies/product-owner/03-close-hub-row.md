# Close the hub's pending row

In `docs/agents/specs/python-client.md`:

- Remove the `#275` row from the **Pending decisions** table.
- In the **Files** table, keep the `packaging.md` row's content list accurate (it already names
  "runtime dependencies and extras, build backend"; add "development tooling lock" if missing).
- Check the **Scope** "Out of scope > An async API" bullet still reads correctly: the HTTP layer
  is now decided ([packaging.md](python-client/packaging.md#http-layer)) and does not block an
  async API.

Finally, `grep -rn "#275" docs/agents/specs/` must return no **Pending decision** marker.

## Files to Change
- `docs/agents/specs/python-client.md` — remove the `#275` row; adjust the Files table and the
  async scope bullet's link.
