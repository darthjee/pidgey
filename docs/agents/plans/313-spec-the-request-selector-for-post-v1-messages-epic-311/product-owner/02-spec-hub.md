# Close the pending decisions in the spec hub
Update `specs/integrations.md`.

- **Goal / scope text:** drop "(decided by #313)" wording that implies it is still open; the selector is decided.
- **Performance and security:** add the points from the issue (identical answers and work for unknown, unlinked and foreign slugs, format validation before use including a trailing newline, no echo of the slug, no new log line) next to the existing "No oracles" bullet.
- **Pending decisions:** remove the #313 bullet and its sentence "No implementation slice that depends on the selector may start before #313 is closed."; remove the table row about the per-organization `Idempotency-Key` scope (decided: it stays).
- **Fold-in map:** add `clients/cli.md` to the `sending.md` row and mention the OpenAPI document and guides.
- Add the Python client follow-up (#315) as an explicit out-of-scope item.

## Files to Change
- `docs/agents/specs/integrations.md` — as above.
