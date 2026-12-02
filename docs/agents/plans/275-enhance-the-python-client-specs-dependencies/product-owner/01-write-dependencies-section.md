# Write the Dependencies section

Replace the `**Pending decision** (#275): …` paragraph of
`docs/agents/specs/python-client/packaging.md > ## Dependencies` with the decisions from the
issue's Solution, keeping the section's existing introduction (the Node zero-dependency rule
and the async constraint). Shape, as the rest of `packaging.md`:

- `### HTTP layer` — **Decision:** standard library `http.client` (+ `json`, `ssl`), zero
  runtime dependencies, and the rule that adding one is a recorded decision. The requirements
  table (no redirect following, timeouts via per-phase socket timeouts, sent vs. not sent by
  phase, TLS default context, connection reuse handed to #283, async not blocked). **Rejected:**
  `urllib.request`, `requests`, `httpx` with their reasons.
- `### Version ranges` — floor only, no upper cap, a cap only for a known break.
- `### Extras` — exactly one, for Django; name, module path and Django floor are #277's.
  **Rejected:** a reserved `[async]` extra, `[dev]`/`[test]` extras.
- `### Build backend and layout` — `poetry-core>=2.0,<3`, metadata in `[project]` (PEP 621),
  `clients/python/pyproject.toml`, package in `clients/python/src/pidgey_client/`, tests outside
  `src/`, sdist + pure-Python wheel. **Rejected:** hatchling, flit-core, setuptools, uv_build.
- `### Development dependencies and lock` — Poetry 2, a Poetry dependency group, committed
  `poetry.lock`, frozen installs (`poetry install` from the lock, `poetry check --lock` in the
  checks). **Rejected:** uv, pipenv, pip-tools/plain pip.
- `### Edge cases` — proxies not supported (parity with Node), system trust store, stale
  keep-alive connection handed to #276/#283, several resolved addresses.
- `### Constraints handed on` — the hand-offs to #276, #277, #278 (image must provide a pinned
  Poetry 2; `darthjee/python:0.2.0` ships pipenv), #279 (required transport test cases against a
  real local server; build smoke check proving zero dependencies), #280, #282 (breaking-change
  rules for dependencies and extras; expected file list at release), #283.

Also update the **Decided** list at the top of the file with one bullet per decision (zero
runtime dependencies on `http.client`; one Django extra; `poetry-core` + `src/` layout; Poetry 2
with a committed lock), and rewrite the sentence in `### Location` that says the in-folder
layout is decided "in [Dependencies](#dependencies) (#275)" so it states the layout and links
to `#build-backend-and-layout`.

## Files to Change
- `docs/agents/specs/python-client/packaging.md` — replace the `#275` marker with the
  Dependencies decisions; extend **Decided**; update the layout sentence in **Location**.
