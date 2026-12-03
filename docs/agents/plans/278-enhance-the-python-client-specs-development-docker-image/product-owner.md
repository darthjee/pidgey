# Product Owner Plan: Enhance the Python client specs: development docker image

Main plan: [plan.md](plan.md)

## Overview

Record #278's decisions in the Python client spec. Nothing outside `docs/agents/specs/` changes:
no Dockerfile, `docker-compose.yml`, `Makefile`, script or CI file is touched (those are written
by the implementation issues of epic #271). `infra` is consulted, but the issue already settles
everything, so no dispatch to it is expected.

## Context

The issue ([278](../../issues/278-enhance-the-python-client-specs-development-docker-image.md))
holds the full decision set, the checked image facts (2026-12-02) and the rejected alternatives.
Summary:

- **Image:** the stock `darthjee/django:0.2.0`, used as is: Python 3.12.16 (the house version),
  Poetry 2.5.1 pinned by the tag, user `app` (uid 1000, home `/home/app`), amd64 and arm64, **no
  Django installed** despite its name. No `dockerfiles/` folder, no build/push target, no
  version variable. This is the same approach as the Node `clients` service on the stock `darthjee/node:0.2.1`.
- **Dependencies:** `POETRY_VIRTUALENVS_IN_PROJECT=true` (venv in `clients/python/.venv`), with
  bind-mounted volumes `docker_volumes/clients_python_venv` and
  `docker_volumes/clients_python_poetry_cache` (each with a committed `.gitkeep`), and
  `clients/python/.venv` git-ignored. The checks start with `poetry check --lock`, then
  `poetry sync`.
- **Compose:** the one-off service `clients_python` (YAML in the issue). It mounts `./clients`,
  `./source/openapi` read-only and the two volumes; no ports, no `depends_on`. It reaches
  `http://integration_app` and `http://mailpit-plain:9025` on the default network.
- **Makefile and scripts:** `clients/scripts/python_checks.sh`, the single entry point
  (`poetry check --lock`, `poetry sync`, then the #280 lint/format/type checks and the #279 tests).
  `make clients-python-checks` runs it in `clients_python`, and `make tests` calls it right after
  `clients-checks`. If #279 decides on integration tests,
  `clients/scripts/python_integration.sh` runs inside the existing `clients-integration`, after
  the Node script, against the same stack. The lock is regenerated with
  `docker compose run --rm clients_python sh -c "cd clients/python && poetry lock"`.
- **Rejected** (with reasons in the issue): a project image `dockerfiles/python_pidgey-base/`;
  baking dependencies with `poetry_builder.sh`; `darthjee/python:0.2.0` (no Poetry);
  `python:3.12-slim`; extending `clients`; folding the Python checks into `clients-checks` or
  `checks.sh`; a separate `clients-python-integration` target.
- **Edge cases:** a stale lock (fails `poetry check --lock`); venv drift (removed by `poetry sync`); the image
  tag moving to a new Python minor (empty `docker_volumes/clients_python_venv`); uid-1000 file
  ownership, as for the Node `clients` service; the empty `clients/python/.venv` created on the host.

## Implementation Steps

### Step 1 — Write the Development environment section of `development.md`

In `docs/agents/specs/python-client/development.md`:

- Add to `## Decided` the summary bullets: the stock image, the `clients_python` service, and
  `make clients-python-checks` run by `make tests`.
- Under `## Development environment`, keep the existing house-version and Poetry paragraphs, and
  replace the `**Pending decision** (#278): …` line with subsections in the house spec style
  (`**Decision:**` line, bullets, `**Rejected:**` list, as in `packaging.md`):
  - `### Image`: the image and the facts checked on 2026-12-02. It says the image carries no
    Django (the `django` extra is installed by Poetry), that Poetry is pinned through the tag, and
    that the tag follows the house version ([packaging.md](packaging.md#python-versions)). Rejected
    options with their reasons.
  - `### Dependencies and cache`: the in-project venv, the two `docker_volumes/` folders and their
    `.gitkeep`, the `.venv` ignore, `poetry check --lock` then `poetry sync`, and why (frozen
    install, no drift).
  - `### Compose service`: the `clients_python` YAML block from the issue, the read-only
    `source/openapi` mount, network reachability, and the rejected alternative (extending `clients`).
  - `### Makefile targets and scripts`: `python_checks.sh` and its order, with placeholders that
    link to the #280 marker ([Lint and types](#lint-and-types)) and the #279 marker
    ([testing.md](testing.md#tests)) rather than repeating them. Then `make clients-python-checks`
    and the `make tests` line, the integration rule conditional on #279, and the lock
    regeneration command. The rejected alternatives.
  - `### Edge cases`: the five edge cases above.
- Hand on to #281 in one sentence (in [testing.md > CI](testing.md#ci)'s direction, linking only):
  the CI image is #281's, and `darthjee/circleci_django` is the natural counterpart for the
  house-version job. Do not edit `testing.md`'s #281 marker.

### Step 2 — Update the hub and the cross-references

- `docs/agents/specs/python-client.md`: delete the #278 row from the `## Pending decisions` table.
  Nothing else in the hub mentions #278; the `## Files` row for `development.md` stays accurate.
- `docs/agents/specs/python-client/packaging.md`:
  - `### Constraints handed on > Development image (#278)`: rewrite it as handed on and decided,
    pointing to [development.md](development.md#image) (`darthjee/django:0.2.0` ships Poetry
    2.5.1), instead of "#278 installs Poetry on top of it or picks another image".
  - The `**Images (house version).**` bullet under `## Python versions`: keep it, and add the
    development image name next to the existing mention of `darthjee/django`, linking
    [development.md](development.md#image).
- Run `grep -rn "#278" docs/agents/specs` and leave no reference that still describes #278 as
  open.

## Files to Change

- `docs/agents/specs/python-client/development.md`: the Decided bullets, and the Development
  environment subsections that replace the #278 marker.
- `docs/agents/specs/python-client.md`: remove the #278 pending-decisions row.
- `docs/agents/specs/python-client/packaging.md`: the Development image constraint is now
  decided, and the house-version images bullet links the decision.

## Notes

- Docs only: `make tests` is unaffected. Check relative links and anchors by hand: the new
  subsections create anchors (`#image`, `#dependencies-and-cache`, `#compose-service`,
  `#makefile-targets-and-scripts`) that `packaging.md` links to.
- Do not touch the #279, #280, #281, #282, #283 or #284 markers; only reference them.
- The issue's original Expected Behavior wording ("where it lives under `dockerfiles/`") was
  overridden on purpose: the decision is a stock image with no folder there. The spec must say
  so explicitly in the Rejected list.
