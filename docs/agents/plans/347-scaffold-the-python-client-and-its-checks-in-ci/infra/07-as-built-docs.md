# As-built docker and pipeline docs

The as-built docs describe the system as built (`docs/agents/contributing.md`), and pipeline changes update `deployment/*.md` in the same change.

- `docs/agents/docker/compose.md`: a `clients_python` row next to `clients` (image, no port, what it runs, its mounts, no `depends_on`, link to `clients/python.md`).
- `docs/agents/docker/makefile.md`: a `clients-python-checks` row, and the `tests` row updated to list it after `clients-checks`.
- `docs/agents/docker/volumes.md`: rows for `./clients` and `./source/openapi` as mounted in `clients_python` (`/home/app/app/...`), `docker_volumes/clients_python_venv` → `/home/app/.venvs` and `docker_volumes/clients_python_poetry_cache` → `/home/app/.cache/pypoetry`.
- `docs/agents/deployment/pipeline.md`:
  - a `clients_python_checks` row in Check jobs (three images, `python_checks.sh`, working-tree step, upload from the 3.12 instance only, no context);
  - `coverage_final`'s `requires` updated;
  - `clients_integration`'s `requires` updated;
  - the Codacy section lists the new partial upload;
  - the npm publish chain's `requires` (through `release_checks`) mention `clients_python_checks`.

## Files to Change
- `docs/agents/docker/compose.md` — `clients_python` row.
- `docs/agents/docker/makefile.md` — new target, `tests` row.
- `docs/agents/docker/volumes.md` — the new mounts.
- `docs/agents/deployment/pipeline.md` — new job and changed `requires`.
