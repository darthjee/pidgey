# Integration tests, README and changelog
Extend the seed: in organization A, create a second integration (`POST /integrations.json`, slug `billing`) with its own active Mailpit connection and a different `fromAddress`, and a token linked to both it and `default` (`_create_token` must accept several ids). Keep the existing tokens as they are. Add two cases: `integration="billing"` delivers from the billing `fromAddress`; an unknown slug raises `422 UNKNOWN_INTEGRATION`.

README: the `send` argument, the backend keyword (with `get_connection` and `MAILERS` `OPTIONS` examples), the `UNKNOWN_INTEGRATION` error, "requires Pidgey 0.7.0 or later; older servers ignore it", and a warning not to build the value from untrusted input.

Changelog: check `git ls-remote --tags origin pidgey-client-python-v0.1.0`. With no tag, add the entry to the `0.1.0` section of `CHANGELOG.md`. With the tag, bump to `0.2.0` (`pyproject.toml`, `_version.py`) with a `## 0.2.0` heading. State the minimum server version in the entry.

## Files to Change
- `clients/python/tests/integration/conftest.py`, `test_send.py` — seed and cases
- `clients/python/README.md` — usage and Django sections
- `clients/python/CHANGELOG.md` (and, only if 0.1.0 is tagged, `pyproject.toml`, `src/pidgey_client/_version.py`)
