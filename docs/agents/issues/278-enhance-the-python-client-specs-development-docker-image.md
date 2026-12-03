# Issue: Enhance the Python client specs: development docker image

## Description

Enhancement sub-issue of epic #271: decide **the development docker image** for the Python client and record the decision in its specs.

- Parent epic: #271 ("Create and publish a Python client for Pidgey").
- Depends on: the *Write the Python client specs* sub-issue of #271.
- Docs only: edits the spec files under `docs/agents/specs/python-client/` and replaces only this sub-issue's **Pending decision** markers in the hub `docs/agents/specs/python-client.md`. No code, CI or agent change.
- Owner: `product-owner`, consulting `infra`.

## Problem

The repository runs no tool on the host: every runtime has a docker image (built under `dockerfiles/` or a stock house image), a docker-compose service and Makefile targets, and `make tests` runs every check (`make clients-checks` for the Node clients). Nothing exists for Python yet.

### Findings (checked 2026-12-02)

- `darthjee/django:0.2.0` is a generic Poetry-based Python image, not a Django one: Python 3.12.16
  (the house version), **Poetry 2.5.1**, `poetry-core` 2.5.0, Debian 12, user `app` (uid 1000,
  home `/home/app`), published for `amd64` and `arm64`. **Django itself is not installed.**
- `darthjee/python:0.2.0`: same Python 3.12.16, same user, but ships `pipenv` and no Poetry.
- `darthjee/scripts:0.8.0` ships a `poetry_builder.sh` (the counterpart of the `yarn_builder.sh`
  used by `dockerfiles/vite_pidgey-base/`), for baking dependencies into an image.
- The Node clients have **no image of their own**: the `clients` compose service runs the stock
  `darthjee/node:0.2.1`, with `node_modules` in bind-mounted volumes under `docker_volumes/`.

## Expected Behavior

- `docs/agents/specs/python-client/development.md` > Development environment states the decisions below:
  - the image (`darthjee/django:0.2.0`, used as is, so no folder under `dockerfiles/`), its Python
    version (3.12.16, the house version) and its Poetry version (2.5.1, pinned by the tag);
  - how dependencies are installed and cached (an in-project venv plus the Poetry cache, both in
    `docker_volumes/` bind mounts; `poetry check --lock` then `poetry sync`);
  - the `clients_python` docker-compose service;
  - the entry script `clients/scripts/python_checks.sh`, the `make clients-python-checks` target run by
    `make tests`, and, conditional on #279, `clients/scripts/python_integration.sh` inside
    `clients-integration`;
  - how to regenerate `poetry.lock` with no tooling on the host.
- The rejected alternatives are recorded with their reasons (as `docs/agents/clients.md` does for the
  Node client).
- The **Pending decision** (#278) marker in `development.md` and the #278 row of the hub
  `docs/agents/specs/python-client.md` pending table are removed; the hub summary reflects the
  decision.
- The development-image constraint in `packaging.md` (Constraints handed on > Development image)
  points to the decision instead of the open choice.
- Docs only: no Dockerfile, compose, Makefile, script or CI change in this issue.

## Solution

Follow the pattern of the Node `clients` service (a stock house image plus bind-mounted dependency volumes) and the existing client targets in the Makefile. Update `development.md`. The decisions to record:

### Image

**Decision:** the stock **`darthjee/django:0.2.0`**, used as is: no Dockerfile under
`dockerfiles/`, no build/push targets, no image version variable. This follows the Node clients, which
run the stock `darthjee/node:0.2.1`.

- Python 3.12.16 = the house version ([packaging.md](../specs/python-client/packaging.md#python-versions)),
  above the 3.11 floor.
- Poetry 2 is pinned **through the image tag** (2.5.1 in `0.2.0`), which meets the "pinned
  Poetry 2" constraint of [development.md](../specs/python-client/development.md#development-environment).
- The name says Django, but the image is the house Poetry base, and Majora uses the same image line. The
  spec states that it carries no Django: the `django` extra is installed by Poetry like any other
  dependency.
- The image follows the house version: when the house images move (packaging.md), the tag moves
  with them.

**Rejected:**

- A project image `dockerfiles/python_pidgey-base/` (`FROM darthjee/python:0.2.0` plus a pinned
  `pip install poetry==…`): one more image to build, push and version for what `darthjee/django`
  already ships. Reconsidered if the house Poetry image stops tracking the house Python version.
- Baking the dependencies into an image with `poetry_builder.sh` (the `vite_pidgey` pattern):
  every `poetry.lock` change would need an image rebuild; the Node clients don't do this either.
- `darthjee/python:0.2.0` as is: no Poetry.
- The official `python:3.12-slim` plus Poetry: not a house image, runs as root, and Poetry is
  unpinned unless added by hand.

### Dependency install and cache

**Decision:** Poetry's virtualenv lives in the project (`POETRY_VIRTUALENVS_IN_PROJECT=true`,
so `clients/python/.venv`). It is kept in a bind-mounted volume, like `node_modules`:

- `./docker_volumes/clients_python_venv` → `/home/app/app/clients/python/.venv`
- `./docker_volumes/clients_python_poetry_cache` → `/home/app/.cache/pypoetry` (Poetry's
  download cache, so a recreated venv does not download everything again)

Both folders hold a committed `.gitkeep`, as the existing `docker_volumes/*` do (`.gitignore`
already ignores their content). `clients/python/.venv` is git-ignored.

The checks entry point starts with `poetry check --lock` (a stale lock fails the checks, as
[packaging.md](../specs/python-client/packaging.md#development-dependencies-and-lock) requires) and
then `poetry sync` (Poetry 2). `poetry sync` installs exactly the lock and removes anything not in
it, so the venv volume cannot drift from the lock; a warm run is a near no-op.

### Compose service

**Decision:** a new one-off service **`clients_python`**, next to `clients`:

```yaml
  # One-off service for the Python client under clients/python/ (see
  # docs/agents/specs/python-client/development.md). Run it with `make clients-python-checks`.
  clients_python:
    image: darthjee/django:0.2.0
    working_dir: /home/app/app
    environment:
      POETRY_VIRTUALENVS_IN_PROJECT: "true"
    volumes:
      - ./clients:/home/app/app/clients
      - ./source/openapi:/home/app/app/source/openapi:ro
      - ./docker_volumes/clients_python_venv:/home/app/app/clients/python/.venv
      - ./docker_volumes/clients_python_poetry_cache:/home/app/.cache/pypoetry
```

- `./source/openapi` is mounted read-only for the OpenAPI types generation and the contract test
  ([library.md](../specs/python-client/library.md#openapi-document)), as in `clients`.
- No `depends_on`. It reaches the integration stack as `http://integration_app` and
  `http://mailpit-plain:9025` on the default compose network; the Makefile target starts that stack,
  as `clients-integration` does today.

**Rejected:** extending `clients`: one container cannot run both Node and Poetry without a
custom image combining the two runtimes.

### Makefile targets and entry scripts

**Decision:**

- **`clients/scripts/python_checks.sh`**: the single entry point for the Python checks, called
  with no argument, from any working directory, by CI (#281) and by the Makefile, like
  `clients/scripts/checks.sh`. It runs `poetry check --lock`, `poetry sync`, then the lint, format and
  type checks (#280) and the tests and coverage (#279). It is a separate script because it runs
  in another image; `checks.sh` stays Node-only.
- **`make clients-python-checks`**: `docker compose run --rm clients_python clients/scripts/python_checks.sh`.
- **`make tests`** calls `$(MAKE) clients-python-checks` right after `$(MAKE) clients-checks`.
  A green `make tests` stays the single local gate.
- **Integration (only if #279 decides on integration tests against a real Pidgey):**
  `clients/scripts/python_integration.sh`, run **inside the existing `clients-integration`
  target**, after the Node script and against the same `integration_app` stack. The stack starts and
  is prepared once, and `integration_app` is stopped whatever the outcome. No separate
  `clients-python-integration` target.
- No image build/push targets (stock image). Regenerating the lock, with nothing on the host:
  `docker compose run --rm clients_python sh -c "cd clients/python && poetry lock"`, documented in
  `development.md`.

**Rejected:** folding the Python checks into `clients-checks`/`checks.sh` (another image); a
separate `clients-python-integration` target (it would start and prepare the integration
stack a second time in `make tests`).

### Scope

- In: the image, the compose service, the volumes, the Makefile targets, and the skeleton and order of the
  Python entry scripts, written into `development.md`, with the hub `python-client.md` row for #278
  removed.
- Out, and handed to their own markers: which linter/formatter/type checker the script runs (#280);
  the test framework, coverage, and whether integration tests exist (#279); the CircleCI images and
  jobs (#281, which would naturally pick `darthjee/circleci_django` for the house-version job, for
  parity with this image); publishing and PyPI tokens (#282). The development service holds no secrets.

### Edge cases

- **Stale lock:** `poetry check --lock` fails the checks.
- **Venv drift** (dependency removed from the lock): `poetry sync` removes it.
- **Image tag moves to a new Python minor:** the venv in the volume was built for the old
  interpreter. `development.md` tells you to empty `docker_volumes/clients_python_venv` when the
  image tag changes.
- **File ownership:** the container runs as uid 1000, like the Node `clients` service; same
  accepted behavior on Linux hosts with a different uid.
- **Empty host folder:** the volume mount creates `clients/python/.venv` on the host as an empty
  directory; it is git-ignored.

### Backward compatibility

Nothing existing changes: `clients`, `clients-checks` and the Node part of `clients-integration` stay
as they are. `make tests` gets one more step (and, if #279 adds them, one more script in
`clients-integration`).

### Testing strategy

Docs-only issue. The issue that implements it verifies that `make clients-python-checks` passes on a fresh
clone (empty volumes, cold cache) and again on a warm second run, and that `make tests` runs it.

### Performance & security

- Warm runs reuse the venv and Poetry cache volumes: `poetry sync` is close to a no-op.
- Everything is pinned: the image by tag (Python 3.12.16, Poetry 2.5.1); the development tools by
  `poetry.lock`.
- No published port and no secrets in `clients_python`.

## Benefits

- The Python client gets a reproducible, host-tool-free environment with the same shape as the
  Node clients (stock house image, bind-mounted dependency volumes, one entry script, run by
  `make tests`).
- No new image to build, push or version.
- Unblocks #279, #280 and #281, which plug their checks and CI into this environment.
