# As-built docs stub

Start the as-built hub of the Python client, so later rows add to it instead of creating it. The full fold-in of the specs stays with #286.

- `docs/agents/clients/python.md`, modelled on the header of `docs/agents/clients/nodejs.md`: what the package is (`pidgey-client` for Python, in `clients/python/`), its status ("scaffold: `__version__` only, no client yet"), the checks (`make clients-python-checks`, which runs `clients/scripts/python_checks.sh`, and the CI job `clients_python_checks` on 3.11, 3.12 and 3.15), the lock and fix one-liners from development.md > Makefile targets and scripts, and a link to the spec hub `docs/agents/specs/python-client.md`.
- `docs/agents/clients.md`: add a row to the folder table (`clients/python/` | the Python library `pidgey-client` | Scaffold: checks only) and a row to the index table linking `clients/python.md`. Change nothing else in `clients.md`.

## Files to Change
- `docs/agents/clients/python.md` — new: the stub.
- `docs/agents/clients.md` — folder table row and index row.
