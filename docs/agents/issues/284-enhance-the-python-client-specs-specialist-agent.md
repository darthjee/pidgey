## Description

Enhancement sub-issue of epic #271: decide **the specialist agent** for the Python client and record the decision in its specs.

- Parent epic: #271 ("Create and publish a Python client for Pidgey").
- Depends on: the *Write the Python client specs* sub-issue of #271.
- Docs only: edits the spec files under `docs/agents/specs/python-client/` and replaces only this sub-issue's **Pending decision** markers in the hub `docs/agents/specs/python-client.md`. No code, CI or agent change.
- Owner: `architect`.

## Problem

The repository has one specialist agent per area under `.claude/agents/` (`nodejs` for `clients/nodejs/`, `cli` for `clients/cli/`). Nothing owns the Python client yet, so its implementation sub-issues have no agent to dispatch to.

## Expected Behavior

- The specs state the new agent (e.g. `python`): its scope (the Python client folder, the Django backend, its tests and packaging), its tools, the docs it reads, and the boundary with `infra` (docker image, CI, release scripts) and `nodejs`.
- Whether the agent definition itself is written in this sub-issue or in an implementation sub-issue is stated.
- The hub `docs/agents/specs/python-client.md` no longer lists a pending decision for this topic.
- Rejected alternatives are recorded with the reason (as `docs/agents/clients.md` does for the Node client).
- The decisions live in a new detail file `docs/agents/specs/python-client/agent.md`, indexed in the hub's **Files** table.

## Solution

Model it on `.claude/agents/nodejs.md`. Write the decisions below into a new detail file `docs/agents/specs/python-client/agent.md`, index it in the hub's **Files** table, reduce the hub's **Ownership** section to a summary and a link, and reword the `#284` references in `testing.md` and `packaging.md`. The agent is **not** created here (see [When the agent definition is written](#when-the-agent-definition-is-written)), so `.claude/agents/`, `AGENTS.md` and the architecture docs do not change in this sub-issue.

## Decisions

Recorded by the enhancement of this issue; the specs implement them. The full decision lands in a
new detail file, `docs/agents/specs/python-client/agent.md`, indexed in the hub's **Files**
table. The hub's [Ownership](../specs/python-client.md#ownership) section is reduced to a summary
plus a link, its **Pending decision** marker is removed, and the `#284` row leaves the
**Pending decisions** table. `testing.md` ("The owning agent is #284's") and `packaging.md`
(Location: "Its owning agent is decided in … (#284)") are reworded to name the agent.

### When the agent definition is written

**Decision:** in an **implementation sub-issue**, not here. This sub-issue stays docs-only, as its
description says.

- Precedent: the Node epic decided its agents in the specs and created them in a dedicated
  implementation issue (#243, PR #255), before the scaffolds (#246, #249).
- Sub-issue 14 of #271 ("Create the implementation sub-issues") creates a dedicated
  **"Create the `python` agent"** sub-issue, owned by `architect` (who owns `.claude/`), placed
  **first** in the implementation order: every later Python implementation sub-issue dispatches
  to it, so it must exist before the scaffold.
- It is not merged into the scaffold sub-issue: the scaffold is dispatched *to* the agent, so the
  agent must exist first (the same ordering as #243 → #246).
- An agent created now, while `clients/python/` does not exist, would be routable to an empty
  scope and would ship ahead of the docs it is told to read.

### Name

**Decision:** `python`.

- It is named like its folder `clients/python/`, the rule recorded in
  [clients.md > Owners](../clients.md#owners) (`nodejs` ↔ `clients/nodejs/`, `cli` ↔
  `clients/cli/`), so ownership is unambiguous.
- No clash: the backend is PHP and a Python command-line client is a non-goal of #271.

### Scope

**Decision:** `python` owns **everything inside `clients/python/`**, the Django backend included:

- `src/pidgey_client/` — `PidgeyClient`, `PidgeyError`, `__version__`, the public exports, the
  generated `_types_v1.py`, `py.typed`, and the `pidgey_client.django` subpackage
  (`EmailBackend`);
- `tests/` — unit, Django and integration tests and their fixtures (the integration *runner* is
  `infra`'s, as for Node);
- `pyproject.toml` (with its `[tool.ruff]`, `[tool.mypy]`, `[tool.pytest]`, `[tool.coverage]`
  sections), `poetry.lock`, the committed expected-file lists `wheel-files.txt` and
  `sdist-files.txt`, `CHANGELOG.md` and the version bump, and the package README.

It does **not** touch: `clients/nodejs/` (`nodejs`), `clients/cli/` (`cli`), `clients/scripts/`,
CI, Docker, compose, `docker_volumes/` or the `Makefile` (`infra`), `source/` (`backend`, including
the OpenAPI document it generates types from but never edits), files directly under `clients/`
(`architect`), `docs/agents/clients.md` + `docs/agents/clients/` and the Python client specs
(`product-owner`), the rest of `docs/agents/` (`architect`), or any file outside
`clients/python/`.

### Boundary with `infra`

**Decision:** the same contract as the Node clients (rule 4 of `nodejs.md`):

- `infra` owns `clients/scripts/python_checks.sh`, `python_smoke_test.sh`,
  `python_integration.sh`, the Python release scripts and `test/python_release_scripts_test.sh`;
  the `clients_python` compose service and its `docker_volumes/clients_python_venv` volume; the
  `make clients-python-checks` target (and its place in `make tests`); the CI jobs
  `clients_python_checks`, `python_release_build`, `python_publish_testpypi`,
  `python_publish_pypi`; and the choice of the stock image `darthjee/django`.
- `python` owns what those scripts call inside the package: the `poetry run …` commands and the
  `pyproject.toml` tool configuration, and the expected-file lists the smoke test compares.
  Renaming or removing a command a shared script calls, or changing the file lists' location,
  needs `infra` in the same PR.
- Neither dispatches the other: `python` reports to `architect` when a script, compose, image or
  CI change is needed.

### Boundary with `nodejs`, `cli`, `backend`, `email` and `security`

**Decision:**

1. **No dispatch between client agents.** `python`, `nodejs` and `cli` have no Agent tool; a
   change needed in another package is reported to `architect`.
2. **Parity.** A behaviour change meant for both libraries (for example a new retry rule) is one
   PR: `architect` dispatches `nodejs` and `python` (independent, so in parallel), then `cli` if
   it exposes the change. The deviations table in
   [library.md](../specs/python-client/library.md#deviations-from-the-node-client) (later its
   as-built counterpart) is the reference: adding, removing or changing a deviation updates it in
   the same PR (`product-owner`).
3. **OpenAPI.** A `/v1` OpenAPI change by `backend` is followed, in the same PR, by `nodejs`
   regenerating `types/` **and** `python` regenerating `_types_v1.py`. `backend.md` and
   `architect.md` extend their existing rule accordingly.
4. **`email`** is consulted (through `architect`) for the Django backend's message mapping, MIME
   and header questions.
5. **`security`** is consulted before adding any dependency, runtime or development (the core
   library keeps zero runtime dependencies).
6. **Release order.** Independent of the Node packages: each package has its own tag
   (`pidgey-client-python-vX.Y.Z`) and release cycle.

### Agent definition contents

**Decision:** modelled on `.claude/agents/nodejs.md`, with the same sections:

- **Frontmatter:** `name: python`; a description naming the `pidgey-client` PyPI package,
  `PidgeyClient`, `PidgeyError`, `send`, error mapping, the retry policy, the OpenAPI-generated
  types, the Django email backend, its pytest tests and `clients/python/`;
  `tools: Read, Edit, Write, Bash` (no Agent tool, as the other specialists).
- **Stack:** Python 3.11 floor, 3.12 house version; Poetry 2, `src/` layout; standard-library
  `http.client`, **zero runtime dependencies**; the `[django]` extra, Django 5.2 and later;
  pytest with 100 % line and branch coverage (`coverage.py`); ruff (lint and format), mypy with
  `django-stubs`; `datamodel-code-generator` for `_types_v1.py`.
- **Commands:** never install packages or run `poetry`/`pip` on the host; every command runs in
  the `clients_python` compose service (`docker compose run --rm clients_python …`) or through
  `make clients-python-checks`, as stated in
  [development.md](../specs/python-client/development.md).
- **Code conventions:** the tests' real HTTP against an in-process server, the per-test
  timeout, no `--no-verify`-style skips; every coverage exclusion carries a reason.
- **Development cycle:** format → lint → type check → tests with coverage, looped until clean.
- **Docs it reads:** the Python client specs (`docs/agents/specs/python-client.md` and its
  folder) until #286 folds them into the as-built docs; from then on the as-built
  `docs/agents/clients.md` and its Python detail file. Never implement a **Pending decision**
  by guessing; follow `docs/agents/contributing.md`.
- **Boundaries:** the two sections above.

The detail file lists these elements; the implementation sub-issue writes the agent file from it.

### Files updated by the agent-creation sub-issue

Not in this sub-issue (docs-only); listed so sub-issue 14 can scope it:

- `.claude/agents/python.md` (new).
- `.claude/agents/architect.md`: the specialist table, the client-routing rules (OpenAPI, parity,
  no cross-dispatch), and the scaffold rule ("Only the scaffold issues … create a package folder")
  naming the Python scaffold sub-issue.
- `.claude/agents/nodejs.md`, `cli.md`, `infra.md`: add `clients/python/` (`python`) to their
  **Do NOT touch** lists; `nodejs.md` also gets the parity/OpenAPI rule.
- `.claude/agents/backend.md`: the OpenAPI rule names `python` too.
- `docs/agents/clients.md > Owners` gets the `python` row when #286 folds the specs; until then the
  spec's `agent.md` is the reference.
- `AGENTS.md` lists no agents, so it does not change; its **Clients** docs row changes with #286.

### Alternatives rejected

| Alternative | Why rejected |
| --- | --- |
| No new agent; widen `nodejs` into a general `clients` agent | Different language, toolchain, lock, image and CI job; the agent prompt would mix two stacks, and it breaks the "agent named like its folder" rule. |
| Two agents: library and Django backend | One distribution, one `pyproject.toml`, one lock and one test run; the Django backend is an optional extra of the same package (`pidgey_client.django`). A split would make most changes cross-agent. |
| `backend` owns it | `architect.md`: client work is never routed to `backend` or `frontend`; `backend` is PHP-only. |
| `architect` implements it | `architect` never implements what belongs to a specialist. |
| Name `python-client`, `pyclient` or `pidgey-python` | Breaks the folder-name rule; `clients/python/` is decided (#275). |
| Create the agent in this sub-issue | This sub-issue is docs-only, the Node precedent (#243) created agents in an implementation issue, and an agent for a folder that does not exist yet would be dispatched to an empty scope. |

### Backward compatibility

No existing behaviour changes. The existing agents only gain `clients/python/` in their
**Do NOT touch** lists, and the architect's routing gains rules; no scope moves between existing
agents (`infra` already owns `clients/scripts/` as a whole).

### Performance and security

- `python` holds no PyPI or TestPyPI token and never uploads: publishing runs only in CI, in the
  `pidgey-testpypi` and `pidgey-pypi` contexts ([packaging.md > Releases](../specs/python-client/packaging.md#releases)).
- It never commits a real token or host; examples use `pdg_example…` and `example.com`.
- It consults `security` before adding any dependency.

### Testing strategy (of this docs-only change)

- `grep -rn "#284" docs/agents/specs` shows no **Pending decision** marker and no `#284` row in
  the hub's **Pending decisions** table.
- `agent.md` is indexed in the hub's **Files** table; every relative link in the changed files
  resolves.
- The agent-creation sub-issue checks its frontmatter (name, description, tools) and that
  every agent file naming another agent's folder stays consistent.

### Consumer guide

**Decision:** out of scope. The agent's scope stays `clients/python/`. Who owns the guides under
`docs/guides/` (the existing Node guide included, and a future `docs/guides/pidgey-python/`) is
decided by #342, for every client at once.
