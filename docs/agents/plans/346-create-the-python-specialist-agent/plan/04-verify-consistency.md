# Verify consistency

There is no automated test for agent definitions, so check the change by review:

1. Compare `python.md` section by section with the spec's "Agent definition contents" and with `nodejs.md`. Every section exists, and every fact is either stated or linked.
2. Check that every relative link added in `.claude/agents/*.md` resolves (for example with a small script that extracts the link targets and runs `test -e` against the file's folder).
3. Check that every command in `python.md` matches the `Makefile`, `docker-compose.yml`, `clients/scripts/python_checks.sh` and `pyproject.toml`. Run `make clients-python-checks` once to confirm it still passes (nothing under `clients/` changed).
4. Run `grep -n "clients/python" .claude/agents/*.md`: every agent with a **Do NOT touch** list (`nodejs`, `cli`, `infra`), and `architect`, name it. Every OpenAPI rule (`architect`, `backend`, `nodejs`) names `python`.
5. Check that `git diff --stat` touches only `.claude/agents/` (plus the plan and issue files already committed).

## Files to Change

- None (verification only).
