# Close the decision in the spec hub

Update `docs/agents/specs/python-client.md`:

- **Files table:** add a row for [agent.md](python-client/agent.md): "The `python` specialist
  agent: when it is created, its name, scope, boundaries with `infra` and the other agents, the
  contents of its definition, the files its creation updates, and the rejected alternatives."
- **`## Ownership`:** replace the `**Pending decision** (#284)` line with a short summary:
  the `python` agent owns `clients/python/` (Django backend included); it is created by the first
  implementation sub-issue of the epic, before the scaffold; details in
  [agent.md](python-client/agent.md) (#284).
- **`## Pending decisions`:** remove the `#284` row from the table, and add a sentence to the
  paragraph of decided topics: the specialist agent is decided (#284,
  [agent.md](python-client/agent.md)). Keep the `#282 follow-up` row. If the table is left with
  only that row, keep the table.
- **`## Scope`:** the bullet "The library's docs, its specialist agent, …" stays; no change
  needed unless it reads as still pending.

## Files to Change
- `docs/agents/specs/python-client.md` — Files row, Ownership summary, Pending decisions table
  and paragraph.
