# Volumes and .gitignore

- Create `docker_volumes/clients_python_venv/.gitkeep` and `docker_volumes/clients_python_poetry_cache/.gitkeep` (empty). The existing `docker_volumes/*/*` and `!docker_volumes/*/.gitkeep` rules already ignore their content.
- `.gitignore`, next to the `clients/*/...` lines: `clients/python/.coverage`, `clients/python/.pytest_cache/`, `clients/python/.ruff_cache/`, `clients/python/.mypy_cache/`. `clients/python/coverage/` is already covered by `clients/*/coverage/`. Without these, the CI "Working tree unchanged" step fails.

## Files to Change
- `docker_volumes/clients_python_venv/.gitkeep` — new.
- `docker_volumes/clients_python_poetry_cache/.gitkeep` — new.
- `.gitignore` — the four tool outputs.
