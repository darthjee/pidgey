# Update the `architect` agent

Make the coordinator aware of the `python` specialist and its routing rules.

- **Specialist table:** add a `python` row after `cli`: `` `clients/python/` — Python client library `pidgey-client` (zero-dependency PyPI package with a Django email backend, pytest, ruff, mypy), and its consumer guide `docs/guides/pidgey-python/` ``.
- **Client routing** (the list under "Client work (`clients/`) is never routed to `backend` or `frontend`"):
  - Parity rule: a behaviour change meant for both libraries is one PR. Dispatch `nodejs` and `python` in parallel (they are independent), then `cli` if it exposes the change. `product-owner` updates the as-built docs and the deviations table (link `../../docs/agents/specs/python-client/library.md#deviations-from-the-node-client` from the agent file) in the same PR.
  - OpenAPI rule: in addition to the `nodejs` work, `python` regenerates `_types_v1.py` and checks its guide (`docs/guides/pidgey-python/`), in the same PR.
  - No dispatch between client agents: generalise "`nodejs` and `cli` never dispatch each other" to cover `python`. A change `python` needs in another package is reported to `architect`.
  - Django backend questions on message mapping, MIME or headers: consult `email`.
  - Scaffold rule: "Only the scaffold issues (#246 for `clients/nodejs/`, #249 for `clients/cli/`, #347 for `clients/python/`) create a package folder."
- Check the rest of the file for statements that list the client agents (for example step 3's guide sentence, which is generic) and add `python` only where a list is explicit.

## Files to Change

- `.claude/agents/architect.md`: the specialist table and the client-routing rules.
