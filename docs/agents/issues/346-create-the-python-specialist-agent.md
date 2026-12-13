# Issue: Create the `python` specialist agent

## Description

Row 1 of the Python client breakdown (epic #271, decided in #285).

Create the `python` specialist agent so the remaining Python sub-issues can be dispatched to it.

- Owner: `architect` (owns `.claude/`).
- Depends on: none.
- Spec: [agent.md](docs/agents/specs/python-client/agent.md) (sections "When the agent is written", "Name", "Scope", "Boundary with `infra`", "Boundary with the other agents", "Agent definition contents", "Files updated by the agent-creation sub-issue", "Security").
- Guide ownership: decided by #342 (`docs/guides/pidgey-python/` → the Python client agent, "recorded when that agent is created").

### Current state

The spec ordered this issue first, but rows 2–5 were implemented without it:

- #347 (scaffold), #348 (PyPI name), #349 (library core) and #350 (retry policy and Idempotency-Key) are merged; `clients/python/` exists with `pyproject.toml`, `poetry.lock`, `src/pidgey_client/` (including `_types_v1.py` and `py.typed`) and `tests/`.
- The `clients_python` compose service, `make clients-python-checks`, `clients/scripts/python_checks.sh` and the `clients_python_checks` CI job exist.
- Rows 6–9 (#351 Django backend, #352 integration tests, #353 release scripts, #354 release pipeline) and #286 (fold the specs) are still open.

The agent is therefore written against the as-built package, not an empty folder.

## Problem

No `python` agent exists in `.claude/agents/`, although `clients/python/` is built (#347–#350) and #351–#354 still have to be dispatched to a Python specialist. Without it, Python work falls to `architect` or a generic agent, and the other agents' boundaries and routing rules don't mention `clients/python/`, its OpenAPI types or its consumer guide.

## Expected Behavior

- `.claude/agents/python.md` exists, with the scope (including `docs/guides/pidgey-python/`), the boundaries and the security rules above, matching the as-built package.
- `architect`, `nodejs`, `cli`, `infra` and `backend` definitions are updated as listed in Scope, including #347 in the scaffold rule.
- Nothing under `clients/` changes.

## Solution

### Scope

In scope:

- `.claude/agents/python.md` (new), following the spec's "Agent definition contents" and modelled on `.claude/agents/nodejs.md` (same sections).
- Its scope: everything inside `clients/python/` **plus** the consumer guide `docs/guides/pidgey-python/` (per #342, mirroring `nodejs` and `docs/guides/pidgey-nodejs/`). It writes and updates that guide in the same change set as any change to the library's options or behaviour.
- `.claude/agents/architect.md`:
  - specialist table: a `python` row (`clients/python/` and its guide `docs/guides/pidgey-python/`);
  - client routing: the parity rule (`nodejs` and `python` dispatched in parallel, then `cli` if it exposes the change; deviations table updated by `product-owner` in the same PR), no dispatch between client agents, and the OpenAPI rule extended to `python` regenerating `_types_v1.py` and checking its guide;
  - scaffold rule: "Only the scaffold issues (#246 for `clients/nodejs/`, #249 for `clients/cli/`, #347 for `clients/python/`) create a package folder."
- `.claude/agents/nodejs.md`: `clients/python/` and `docs/guides/pidgey-python/` (`python`) in **Do NOT touch**; a "Boundary with `python`" section with the parity and OpenAPI rules.
- `.claude/agents/cli.md`: `clients/python/` (`python`) in **Do NOT touch**; the `docs/guides/` list names the Python client guide (`python`).
- `.claude/agents/infra.md`: `clients/python/` (`python`) in **Do NOT touch**; its `clients/scripts/` line names the Python scripts and says the `poetry run ...` commands they call belong to `python`.
- `.claude/agents/backend.md`: the OpenAPI rule names `python` regenerating `_types_v1.py` too.

Out of scope:

- Any change under `clients/python/` or `clients/scripts/` (no package folder is created or modified).
- Writing `docs/guides/pidgey-python/` (#361).
- `docs/agents/clients.md > Owners` (gets the `python` row in #286) and `AGENTS.md` (lists no agents).
- `email.md`, `security.md`, `product-owner.md`, `frontend.md`: unchanged. Their routing is generic, and `architect` drives consultations.

### Alternative solutions

The spec's "Alternatives rejected" table still holds (no general `clients` agent, no library/Django split, not `backend` or `architect`, the name `python`). The as-built state adds nothing new: implementing rows 2–5 without the agent worked, but leaving the agent out would send #351–#354 and future maintenance through `architect` or a generic agent, which the specialist model forbids.

### Edge cases

- **Write to the as-built state.** The agent's Stack and Commands sections are checked against the real files (`pyproject.toml`: `requires-python >=3.11`, ruff, mypy, pytest, coverage, `datamodel-code-generator`; `docker-compose.yml`: the `clients_python` service with the `clients_python_venv` and `clients_python_poetry_cache` volumes; `make clients-python-checks`). Where the spec and the as-built files differ, the files win and the difference is reported to `product-owner` for #286.
- **Django before #351.** The description and scope already list `pidgey_client.django` (`EmailBackend`) and the `[django]` extra, even though #351 is open: the agent is the one dispatched to build it.
- **Docs it reads.** The specs under `docs/agents/specs/python-client/` until #286 folds them; from then on `docs/agents/clients.md` and its Python detail file. #286 updates the agent's pointer when it folds the specs, the same way #229 did for Node.
- **Guide not yet written.** The agent's guide clause applies once `docs/guides/pidgey-python/` exists; until then it creates the guide only when an issue asks for it.

### Backward compatibility

No behaviour changes and no scope moves between existing agents. `nodejs`, `cli`, `infra` and `backend` only gain `clients/python/` (and the Python guide) in their **Do NOT touch** lists or name `python` in rules they already have. `infra` already owns all of `clients/scripts/`.

### Testing strategy

There is no automated test for agent definitions. Check the change by:

1. Comparing `python.md` section by section with the spec's "Agent definition contents" and with `nodejs.md`.
2. Checking that every relative link in the changed agent files resolves.
3. Checking that the commands in `python.md` match the Makefile, compose and `pyproject.toml`; running `make clients-python-checks` once confirms they still pass (nothing under `clients/python/` changes).
4. Checking consistency: every agent with a **Do NOT touch** list names `clients/python/`, and every OpenAPI rule names `python`.

### Performance & security considerations

Performance: none (documentation only).

Security, as the spec's "Security" section, stated in `python.md`:

- `python` holds no PyPI or TestPyPI token and never uploads; publishing runs only in CI (`pidgey-testpypi` and `pidgey-pypi` contexts).
- It never commits a real token or host; examples use `pdg_example...` and `example.com`.
- It consults `security` (through `architect`) before adding any runtime or development dependency; the core library keeps zero runtime dependencies.

### Ordering

Land this issue before #351, #352 and #353 are dispatched, since they are the first remaining sub-issues owned by `python` (in whole or in part). Their bodies don't change.

### Follow-ups

- Writing the Python consumer guide `docs/guides/pidgey-python/` is #361, a sub-issue of #271 owned by `python`, after this issue and #351.

## Benefits

- #351–#354 and future Python maintenance are dispatched to a specialist that knows the Python stack and its boundaries.
- Client routing (parity, OpenAPI, guides) covers all three client packages.
