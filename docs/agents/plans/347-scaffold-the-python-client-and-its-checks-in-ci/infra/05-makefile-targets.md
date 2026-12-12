# Makefile targets

- Add `clients-python-checks:` running `docker compose run --rm clients_python clients/scripts/python_checks.sh`, next to `clients-checks`, and add it to `.PHONY` if the Makefile declares one.
- In `tests:`, add `$(MAKE) clients-python-checks` right after `$(MAKE) clients-checks` and before `$(MAKE) clients-integration`.
- No image build or push target (stock image). `clients-checks` and `clients-integration` are unchanged.
- Run `make clients-python-checks` twice (a cold and a warm run). Both are green, and `git status --porcelain` is empty after them, including under `docker_volumes/`.

## Files to Change
- `Makefile` — new target and its place in `tests`.
