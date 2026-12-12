# Development dependencies and poetry.lock

Add the development group with exactly the tools this issue runs, and generate the lock inside the development image, so no tooling is needed on the host.

- `[tool.poetry.group.dev.dependencies]`: `ruff`, `mypy`, `pytest`, `pytest-timeout`, `coverage`, each pinned to an exact version (`==`), for byte-stable formatting (development.md > Generated module, Tool upgrade edge case).
- Generate the lock: `docker compose run --rm clients_python sh -c "cd clients/python && poetry lock"` (or `docker run --rm -v "$PWD/clients:/home/app/app/clients" -w /home/app/app/clients/python darthjee/django:0.2.0 poetry lock` before the compose service exists).
- Commit `poetry.lock`. `poetry check --lock` must pass.

## Files to Change
- `clients/python/pyproject.toml` — add the development group.
- `clients/python/poetry.lock` — new: generated, committed.
