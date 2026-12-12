# Amend the spec for the virtualenv mount

Update `docs/agents/specs/python-client/development.md` before any code, so the spec matches what gets built (decided in #347, Edge cases).

- **Decided** list and **Dependencies and cache:** the virtualenv lives in Poetry's virtualenvs path, `POETRY_VIRTUALENVS_PATH=/home/app/.venvs`, not in the project. The volume table row becomes `docker_volumes/clients_python_venv` → `/home/app/.venvs`, holding "the virtualenv, in a subfolder named by Poetry". Record the reason: with an in-project venv, the first `poetry sync` wipes the mounted folder and deletes its committed `.gitkeep` (checked on 2026-12-12, Poetry 2.5.1). Move the in-project option to **Rejected**, with that reason.
- Remove the "`clients/python/.venv` is git-ignored too" sentence, or say it is not used.
- **Compose service** YAML: `POETRY_VIRTUALENVS_PATH: /home/app/.venvs` instead of `POETRY_VIRTUALENVS_IN_PROJECT: "true"`, and the venv volume line pointing at `/home/app/.venvs`.
- **Edge cases:** "Image tag moving to a new Python minor": Poetry creates a new subfolder for the new interpreter, so no manual emptying is needed. The old subfolder can be deleted by hand, keeping `.gitkeep`. "Empty host folder": drop the `clients/python/.venv` remark.
- **Cache folders** edge case: add `.pytest_cache/` and `.coverage`, and say they are git-ignored.
- Search the other spec files (`grep -rn "\.venv\|VIRTUALENVS_IN_PROJECT" docs/agents/specs/`) and update any other mention the same way.

## Files to Change
- `docs/agents/specs/python-client/development.md` — the virtualenv mount, its rejected alternative, edge cases.
- `docs/agents/specs/python-client/*.md` — any other `.venv` / `VIRTUALENVS_IN_PROJECT` mention.
