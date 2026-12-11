# Write the agent detail file

Create `docs/agents/specs/python-client/agent.md`, the full record of the #284 decision, in the
style of the other detail files (a short intro naming the parent hub, then one `##` section per
decision, each with a `**Decision:**` line and its reasons). Content, from the issue's
`## Decisions`:

1. **Intro** — the Python client gets a specialist agent, as `clients/nodejs/` and
   `clients/cli/` have `nodejs` and `cli` ([clients.md > Owners](../../clients.md#owners)).
2. **When the agent is written** — by a dedicated implementation sub-issue ("Create the `python`
   agent", owned by `architect`), created by sub-issue 14 of #271 and ordered **first**, before
   the scaffold; the Node precedent (#243 before #246/#249); why not now and why not merged into
   the scaffold.
3. **Name** — `python`, after its folder `clients/python/` ([packaging.md > Location](packaging.md#location)).
4. **Scope** — everything inside `clients/python/` including the Django backend (list the items:
   `src/pidgey_client/` with `_types_v1.py`, `py.typed` and `pidgey_client.django`; `tests/`;
   `pyproject.toml` and its tool sections; `poetry.lock`; `wheel-files.txt`, `sdist-files.txt`;
   `CHANGELOG.md` and the version bump; the package README), and the **Do NOT touch** list.
5. **Boundary with `infra`** — what `infra` owns (`clients/scripts/python_*.sh`, the release
   scripts and their test, the `clients_python` compose service and its volume,
   `make clients-python-checks`, the CI jobs, the image choice); what `python` owns (the
   `poetry run …` commands and tool config those scripts call, the expected-file lists); the
   same-PR rule for renames; no cross-dispatch.
6. **Boundaries with `nodejs`, `cli`, `backend`, `email`, `security`** — the six numbered rules
   (no cross-dispatch, parity PRs with the deviations table, OpenAPI regeneration in both
   clients, `email` for the Django mapping, `security` before any dependency, independent
   releases).
7. **Agent definition contents** — frontmatter (`name`, description, `tools: Read, Edit, Write,
   Bash`), stack, commands (docker-only), code conventions, development cycle, the docs it reads
   (these specs until #286, then the as-built docs). Link the spec files that hold each fact
   (`development.md`, `testing.md`, `packaging.md`, `library.md`, `django.md`) rather than
   restating their details.
8. **Files the agent-creation sub-issue updates** — `.claude/agents/python.md` (new),
   `architect.md`, `nodejs.md`, `cli.md`, `infra.md`, `backend.md`; `clients.md > Owners` with
   #286; `AGENTS.md` unchanged.
9. **Security** — no PyPI/TestPyPI token, never uploads, placeholder examples only, `security`
   before any dependency.
10. **Consumer guide** — out of scope; decided by #342.
11. **Alternatives rejected** — the table from the issue (widen `nodejs`, two agents, `backend`,
    `architect`, other names, create the agent now).

## Files to Change
- `docs/agents/specs/python-client/agent.md` — new file with the sections above.
