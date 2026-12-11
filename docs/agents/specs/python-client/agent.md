# Python Client: Specialist Agent (spec)

Part of the [Python client spec](../python-client.md). Which specialist agent owns the Python
client, when it is created, what it owns and how it relates to the other agents. Decided by #284.

The Python client gets a specialist agent, as `clients/nodejs/` and `clients/cli/` have the
`nodejs` and `cli` agents ([clients.md > Owners](../../clients.md#owners)). This sub-issue is
docs-only: the agent itself is created by a later implementation sub-issue of #271.

## When the agent is written

**Decision:** in an **implementation sub-issue**, not in #284.

- Precedent: the Node epic decided its agents in the specs and created them in a dedicated
  implementation issue (#243, PR #255), before the scaffolds (#246, #249).
- Sub-issue 14 of #271 ("Create the implementation sub-issues") creates a dedicated "Create the
  `python` agent" sub-issue, owned by `architect` (who owns `.claude/`), ordered **first**: every
  later Python implementation sub-issue is dispatched to the agent, so it must exist before the
  scaffold.
- It is not merged into the scaffold sub-issue: the scaffold is dispatched *to* the agent (the
  same ordering as #243 before #246).
- Creating it now, while `clients/python/` does not exist, would make it routable to an empty
  scope and ship it ahead of the docs it is told to read.

## Name

**Decision:** `python`.

- It is named like its folder `clients/python/`
  ([packaging.md > Location](packaging.md#location)), the rule recorded in
  [clients.md > Owners](../../clients.md#owners) (`nodejs` for `clients/nodejs/`, `cli` for
  `clients/cli/`), so ownership is unambiguous.
- No clash: the backend is PHP, and a Python command-line client is a non-goal of #271.

## Scope

**Decision:** `python` owns **everything inside `clients/python/`**, the Django backend included:

- `src/pidgey_client/`: `PidgeyClient`, `PidgeyError`, `__version__`, the public exports, the
  generated `_types_v1.py`, `py.typed`, and the `pidgey_client.django` subpackage
  (`EmailBackend`);
- `tests/`: unit, Django and integration tests and their fixtures (the integration *runner* is
  `infra`'s, as for Node);
- `pyproject.toml` with its tool sections (`[tool.ruff]`, `[tool.mypy]`, `[tool.pytest]`,
  `[tool.coverage]`), `poetry.lock`, the committed expected-file lists `wheel-files.txt` and
  `sdist-files.txt`, `CHANGELOG.md` with the version bump, and the package README.

It does **not** touch:

- `clients/nodejs/` (`nodejs`) and `clients/cli/` (`cli`);
- `clients/scripts/`, CI, Docker, compose, `docker_volumes/` and the `Makefile` (`infra`);
- `source/` (`backend`), including the OpenAPI document it generates types from but never edits;
- files directly under `clients/` (`architect`);
- `docs/agents/clients.md` with `docs/agents/clients/`, and the Python client specs
  (`product-owner`);
- the rest of `docs/agents/` (`architect`), or any file outside `clients/python/`.

## Boundary with `infra`

**Decision:** the same contract as the Node clients.

- `infra` owns `clients/scripts/python_checks.sh`, `python_smoke_test.sh`,
  `python_integration.sh`, the Python release scripts and `test/python_release_scripts_test.sh`;
  the `clients_python` compose service and its `docker_volumes/clients_python_venv` volume; the
  `make clients-python-checks` target and its place in `make tests`; the CI jobs
  `clients_python_checks`, `python_release_build`, `python_publish_testpypi` and
  `python_publish_pypi`; and the choice of the stock image `darthjee/django`
  ([development.md](development.md#development-environment),
  [testing.md > CI](testing.md#ci)).
- `python` owns what those scripts call inside the package: the `poetry run ...` commands, the
  `pyproject.toml` tool configuration, and the expected-file lists the smoke test compares.
- Renaming or removing a command a shared script calls, or moving the file lists, needs `infra`
  in the same PR.
- Neither dispatches the other: `python` reports to `architect` when a script, compose, image or
  CI change is needed.

## Boundary with the other agents

**Decision:**

1. **No dispatch between client agents.** `python`, `nodejs` and `cli` have no Agent tool; a
   change needed in another package is reported to `architect`.
2. **Parity.** A behaviour change meant for both libraries (for example a new retry rule) is one
   PR: `architect` dispatches `nodejs` and `python` (independent, so in parallel), then `cli` if
   it exposes the change. The
   [deviations table](library.md#deviations-from-the-node-client) (later its as-built
   counterpart) is the reference: adding, removing or changing a deviation updates it in the same
   PR (`product-owner`).
3. **OpenAPI.** A `/v1` OpenAPI change by `backend` is followed, in the same PR, by `nodejs`
   regenerating `types/` **and** `python` regenerating `_types_v1.py`.
4. **`email`** is consulted (through `architect`) for the Django backend's message mapping, MIME
   and header questions.
5. **`security`** is consulted before adding any dependency, runtime or development (the core
   library keeps zero runtime dependencies).
6. **Releases are independent.** Each package has its own tag (`pidgey-client-python-vX.Y.Z`) and
   release cycle ([packaging.md > Releases](packaging.md#releases)).

## Agent definition contents

**Decision:** modelled on `.claude/agents/nodejs.md`, with the same sections. The implementation
sub-issue writes the agent file from this list, linking the spec files that hold each fact rather
than restating them.

- **Frontmatter:** `name: python`; a description naming the `pidgey-client` PyPI package,
  `PidgeyClient`, `PidgeyError`, `send`, error mapping, the retry policy, the OpenAPI-generated
  types, the Django email backend, its pytest tests and `clients/python/`;
  `tools: Read, Edit, Write, Bash` (no Agent tool, as for the other specialists).
- **Stack:** Python 3.11 floor, 3.12 house version; Poetry 2, `src/` layout; standard-library
  `http.client`, **zero runtime dependencies**; the `[django]` extra, Django 5.2 and later;
  pytest with 100 % line and branch coverage; ruff (lint and format); mypy with `django-stubs`;
  `datamodel-code-generator` for `_types_v1.py`
  ([packaging.md](packaging.md), [development.md](development.md),
  [django.md](django.md)).
- **Commands:** never install packages or run `poetry` or `pip` on the host; every command runs
  in the `clients_python` compose service (`docker compose run --rm clients_python ...`) or
  through `make clients-python-checks` ([development.md](development.md)).
- **Code conventions:** the tests' real HTTP against an in-process server, the per-test timeout,
  no skipped hooks, and every coverage exclusion carries a reason
  ([testing.md](testing.md), [library.md](library.md)).
- **Development cycle:** format, lint, type check, tests with coverage, looped until clean.
- **Docs it reads:** these specs until #286 folds them into the as-built docs; from then on
  `docs/agents/clients.md` and its Python detail file. It never implements a **Pending
  decision** by guessing, and follows `docs/agents/contributing.md`.
- **Boundaries:** the two sections above.

## Files updated by the agent-creation sub-issue

Not part of #284 (docs-only); listed so sub-issue 14 of #271 can scope it:

- `.claude/agents/python.md` (new).
- `.claude/agents/architect.md`: the specialist table, the client-routing rules (OpenAPI, parity,
  no cross-dispatch) and the scaffold rule ("Only the scaffold issues ... create a package
  folder"), naming the Python scaffold sub-issue.
- `.claude/agents/nodejs.md`, `cli.md` and `infra.md`: add `clients/python/` (`python`) to their
  **Do NOT touch** lists; `nodejs.md` also gets the parity and OpenAPI rules.
- `.claude/agents/backend.md`: the OpenAPI rule names `python` too.
- `docs/agents/clients.md > Owners` gets the `python` row when #286 folds the specs; until then
  this file is the reference.
- `AGENTS.md` lists no agents, so it does not change; its **Clients** docs row changes with #286.

## Alternatives rejected

| Alternative | Why rejected |
| --- | --- |
| No new agent; widen `nodejs` into a general `clients` agent | Different language, toolchain, lock, image and CI job; the prompt would mix two stacks, and it breaks the "agent named like its folder" rule. |
| Two agents: library and Django backend | One distribution, one `pyproject.toml`, one lock and one test run; the Django backend is an optional extra of the same package (`pidgey_client.django`). A split would make most changes cross-agent. |
| `backend` owns it | Client work is never routed to `backend` or `frontend`; `backend` is PHP-only. |
| `architect` implements it | `architect` never implements what belongs to a specialist. |
| Name `python-client`, `pyclient` or `pidgey-python` | Breaks the folder-name rule; `clients/python/` is decided (#275). |
| Create the agent in #284 | #284 is docs-only, the Node precedent (#243) created agents in an implementation issue, and an agent for a folder that does not exist yet would be dispatched to an empty scope. |

## Backward compatibility

No existing behaviour changes. The existing agents only gain `clients/python/` in their **Do NOT
touch** lists and the architect's routing gains rules; no scope moves between existing agents
(`infra` already owns `clients/scripts/` as a whole).

## Security

- `python` holds no PyPI or TestPyPI token and never uploads: publishing runs only in CI, in the
  `pidgey-testpypi` and `pidgey-pypi` contexts
  ([packaging.md > Releases](packaging.md#releases)).
- It never commits a real token or host; examples use `pdg_example...` and `example.com`.
- It consults `security` before adding any dependency.

## Consumer guide

**Decision:** out of scope. The agent's scope stays `clients/python/`. Who owns the guides under
`docs/guides/` (the existing Node guide included, and a future `docs/guides/pidgey-python/`) is
decided by #342, for every client at once.
