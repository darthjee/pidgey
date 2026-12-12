# README and as-built docs

Document the client as built, in the same change set.

- `clients/python/README.md` (new) is the PyPI long description; add `readme = "README.md"` to `[project]` in `pyproject.toml`. It covers:
  - installation and the Python 3.11 floor;
  - usage (the library.md > Surface example, with placeholder tokens and `example.com` hosts);
  - the options table;
  - errors: `PidgeyError`, its attributes and codes, and what `possibly_sent` means;
  - the cleartext rule and `allow_insecure_http`;
  - TLS always verified, with private CAs through `SSL_CERT_FILE` / `SSL_CERT_DIR`;
  - timeouts and `total_timeout`;
  - the several-addresses caveat (a black-holed first address can use up the attempt);
  - that one client can be shared across threads and survives `fork()`;
  - that interrupts (`KeyboardInterrupt`) leave delivery unknown;
  - that the library logs nothing and ignores proxies.
  It must leave out retries and the worst-case-duration paragraph (#350 adds them) and says nothing about Django (#351).
- `docs/agents/clients/python.md`:
  - status: library core (single attempt, no retries until #350);
  - a short module overview (the table of plan.md);
  - the new dev dependencies;
  - under Commands, the regeneration one-liner for `_types_v1.py`, run in the `clients_python` service with the exact arguments the up-to-date test uses.
- `docs/agents/clients.md`: the `clients/python/` row status changes from "Scaffold: checks only." to "Library core (no retries yet)." Update the python.md index row description to match.
- Do not touch the specs under `docs/agents/specs/python-client/` (#286 folds them in), unless the implementation had to change a decision, in which case update the spec first.

## Files to Change
- `clients/python/README.md` — new.
- `clients/python/pyproject.toml` — `readme = "README.md"`.
- `docs/agents/clients/python.md` — status, modules, commands, dev dependencies.
- `docs/agents/clients.md` — status row and index row.
