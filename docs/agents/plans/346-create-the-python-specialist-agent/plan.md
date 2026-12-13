# Plan: Create the `python` specialist agent

Issue: [346-create-the-python-specialist-agent.md](../../issues/346-create-the-python-specialist-agent.md)

## Overview

Add `.claude/agents/python.md`, the specialist for `clients/python/` (the `pidgey-client` PyPI package) and its future consumer guide `docs/guides/pidgey-python/`. Update the definitions of `architect`, `nodejs`, `cli`, `infra` and `backend` so their scopes, **Do NOT touch** lists and client-routing rules cover the Python package. The work is documentation only: every file is under `.claude/agents/`, which `architect` owns, so there is no specialist split.

## Context

- Spec: [agent.md](../../specs/python-client/agent.md) ("Scope", "Boundary with `infra`", "Boundary with the other agents", "Agent definition contents", "Files updated by the agent-creation sub-issue", "Security"). It is a docs-only spec, not a declared spec hub.
- #342 decided that `docs/guides/pidgey-python/` belongs to the Python client agent, recorded when the agent is created. Writing the guide is #361.
- Rows 2–5 of epic #271 (#347–#350) are merged, so the agent is written against the as-built package. Where the spec and the files differ, the files win, for example:
  - mypy runs without `django-stubs`, and there is no `[django]` extra yet: both arrive with #351;
  - the classifiers list Python 3.11, 3.12 and 3.15;
  - a second volume, `clients_python_poetry_cache`, exists;
  - the integration and release scripts (#352, #353) don't exist yet: only `python_checks.sh` does.
- As-built commands: `make clients-python-checks` runs `docker compose run --rm clients_python clients/scripts/python_checks.sh`. That script runs `poetry check --lock`, `poetry sync`, `poetry run ruff format --check`, `poetry run ruff check`, `poetry run mypy`, `poetry run coverage run -m pytest` (100 % line and branch, `fail_under = 100`), `coverage report` and `coverage lcov`. The tests live in `tests/unit/` with helpers in `tests/support/` (an in-process server), and `pytest-timeout` sets a per-test timeout of 10 s.

## Steps

- [01 — Write the `python` agent](plan/01-write-python-agent.md)
- [02 — Update the `architect` agent](plan/02-update-architect-agent.md)
- [03 — Update the `nodejs`, `cli`, `infra` and `backend` agents](plan/03-update-other-agents.md)
- [04 — Verify consistency](plan/04-verify-consistency.md)

## CI Checks

No CI job covers `.claude/agents/`. `make clients-python-checks` (CI job `clients_python_checks`) is run once to confirm that the commands the agent documents still pass; nothing under `clients/` changes.

## Notes

- `docs/agents/clients.md > Owners` and the "Docs it reads" pointer move with #286; `AGENTS.md` doesn't change.
- `email.md`, `security.md`, `product-owner.md` and `frontend.md` don't change.
- Land this before #351, #352 and #353 are dispatched.
