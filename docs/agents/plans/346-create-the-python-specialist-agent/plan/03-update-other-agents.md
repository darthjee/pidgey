# Update the `nodejs`, `cli`, `infra` and `backend` agents

Add the Python package to the boundaries of the existing agents. Scope doesn't move between them.

- **`nodejs.md`:**
  - add `clients/python/` and `docs/guides/pidgey-python/` (`python`) to **Do NOT touch**;
  - add a "Boundary with `python`" section: no dispatch between them (report to `architect`); parity changes are one PR, with `nodejs` and `python` dispatched in parallel and the deviations table updated by `product-owner`; a `/v1` OpenAPI change regenerates both `types/` and `_types_v1.py` in the same PR; releases are independent.
- **`cli.md`:** add `clients/python/` (`python`) to **Do NOT touch**, and the Python client guide (`python`) to the `docs/guides/` list.
- **`infra.md`:**
  - add `clients/python/` (`python`) to **Do NOT touch**;
  - in "You own", extend the as-built lists: the `clients_python` compose service with its `docker_volumes/clients_python_venv` and `clients_python_poetry_cache` volumes; `make clients-python-checks` and its place in `make tests`; the CI job `clients_python_checks`;
  - the `clients/scripts/` line names `python_checks.sh` (and the later Python integration, smoke and release scripts) and says that the `poetry run ...` commands they call belong to `python`;
  - list only what exists: #352–#354 add their own entries.
- **`backend.md`:** the OpenAPI rule says a `/v1` OpenAPI change also has `python` regenerate `_types_v1.py` in `clients/python/`, coordinated by `architect`.

## Files to Change

- `.claude/agents/nodejs.md`: **Do NOT touch**, and the new "Boundary with `python`" section.
- `.claude/agents/cli.md`: **Do NOT touch** and the guide list.
- `.claude/agents/infra.md`: **Do NOT touch**, the Python compose, Makefile, CI and script entries.
- `.claude/agents/backend.md`: the OpenAPI rule.
