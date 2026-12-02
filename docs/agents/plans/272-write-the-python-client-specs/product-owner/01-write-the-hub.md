# Write the hub

Create `docs/agents/specs/python-client.md`, modelled on the former `docs/agents/specs/node-client.md` (`git show 1da0826^:docs/agents/specs/node-client.md`):

- **Title** `# Python Client (spec)` and a **status line**: "Spec of a feature **not built yet**. Parent epic: #271 ("Create and publish a Python client for Pidgey")."
- **Purpose**: why a Python client (consumers hand-roll the request, the Bearer header, the error envelope and the retry decision); first consumer Majora's Django backend; the as-built API docs it consumes, and the rule that the as-built docs win on conflicts.
- **Scope**: in scope and out of scope exactly as listed in issue #272's Solution > Scope (no Python CLI, no async API, admin API, future message fields, backend changes, consumer-project changes). Note that epic #271 lifts the "Other languages" non-goal of `docs/agents/clients.md` for Python, and that `clients.md` is updated by #286.
- **Files**: an index table of the six detail files with one-line contents.
- **Ownership**: the specialist agent paragraph with `**Pending decision** (#284): which agent owns the Python client, and with what scope?`.
- **Pending decisions**: the table of every marker (issue, question, file), matching the markers written in steps 02–03 exactly; the cross-cutting rule (one owning marker, others link to it).
- **Conventions**: source of truth (the specs, not the #271 body), the examples rule, and the known conflict (#271's notes sample `from`, several `to`, `cc`, `bcc`; the spec keeps the v1 fields, Django mapping pending in #277).

## Files to Change
- `docs/agents/specs/python-client.md` — new hub.
