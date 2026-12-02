# Index the hub and verify

In `docs/agents/specs.md`, `## Specs` section: replace the line "No spec in progress." with the table used before #229:

```markdown
| Spec | Purpose |
| --- | --- |
| [python-client](specs/python-client.md) | Python library for `POST /v1/messages` with an optional Django email backend, published on PyPI (epic #271). Not built yet; open decisions are owned by #273–#284. |
```

Then verify by hand:
- every relative link in the new files and in the new row resolves to an existing file or heading;
- `grep -rn "Pending decision" docs/agents/specs/python-client*` lists only markers citing #273–#284, and the hub's table matches that list exactly;
- each of #273–#284 owns at least one marker;
- `git diff --stat origin/main` shows only `docs/agents/specs.md`, `docs/agents/specs/python-client.md`, `docs/agents/specs/python-client/*.md` (plus the issue and plan files);
- no real token, host or Majora production value appears.

## Files to Change
- `docs/agents/specs.md` — add the `python-client` row to the `## Specs` table.
