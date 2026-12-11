# Reword the #284 references in the detail files

Two detail files defer to #284 for the owning agent; make them name it.

- `docs/agents/specs/python-client/testing.md` (CI section, around "The owning agent is
  #284's"): say the jobs are owned by `infra` and the package files they run by `python`
  ([agent.md > Boundary with `infra`](agent.md)), linking the right anchor.
- `docs/agents/specs/python-client/packaging.md` (Location, "Its owning agent is decided in
  [Ownership](../python-client.md#ownership) (#284)"): say its owning agent is `python`, named
  after the folder ([agent.md](agent.md)).

After editing, run `grep -rn "#284" docs/agents/specs` and check that no pending marker or
pending-table row remains, and that every link added in steps 01–03 resolves (file and anchor).

## Files to Change
- `docs/agents/specs/python-client/testing.md` — name the owning agents.
- `docs/agents/specs/python-client/packaging.md` — name the owning agent.
