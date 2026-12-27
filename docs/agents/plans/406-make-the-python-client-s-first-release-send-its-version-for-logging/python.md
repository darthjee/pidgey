# Plan: Make the Python client's first release send its version for logging

Issue: [406-make-the-python-client-s-first-release-send-its-version-for-logging.md](../../issues/406-make-the-python-client-s-first-release-send-its-version-for-logging.md)

## Overview
Test-only change under `clients/python/tests/`: one shared helper that checks the format of a sent `User-Agent`, used by a client test and a Django backend test.

## Context
The library already sends `User-Agent: pidgey-client-python/<__version__>` (`src/pidgey_client/_transport.py`). The server (`source/lib/Http/ClientIdentity.php`) logs the version as `unknown` when it does not match its format.

Spec: [Client version logging](docs/agents/specs/client-version-logging.md)
Spec revision: `sha256:75acf950b1e2b00f4179be2f808524a18b34fc971a7fec08629960601263cf0c`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Add the helper and test it
Create `tests/support/user_agent.py` with a function (for example `assert_recognized_user_agent(value: str | None) -> None`) that requires:

- a full match (`re.fullmatch`) of `pidgey-client-python/<version>`;
- `<version>` matching `[0-9]+\.[0-9]+\.[0-9]+[A-Za-z0-9.+\-]*` (`[0-9]`, not `\d`);
- `<version>` of at most 32 characters.

The product name is a literal in the helper, not read from the library. Add `tests/unit/test_user_agent.py`, parametrized:

- accepted: `0.1.0`, `0.2.0rc1`, `0.2.0.post1`, `0.2.0.dev1`, `0.2.0+local`, a version of exactly 32 characters;
- rejected: `1.0`, `1!1.0.0`, a version of 33 characters, a non-ASCII digit, another product name, a trailing second product, `None`.

Relies on: [Reading the `User-Agent`](docs/agents/specs/client-version-logging.md#reading-the-user-agent), [Testing](docs/agents/specs/client-version-logging.md#testing)

### Step 2 — Check the header actually sent
- In `tests/unit/test_client.py`, send once to the local `server` and pass `server.requests[0].headers["User-Agent"]` to the helper. Leave `test_request` and its exact-header assertion as they are.
- In `tests/unit/django/test_backend.py`, send through Django's `send_mail` with the `pidgey` fixture and check the received header with the same helper.

Relies on: [Python library](docs/agents/specs/client-version-logging.md#python-library)

## Files to Change
- `clients/python/tests/support/user_agent.py` — new helper.
- `clients/python/tests/unit/test_user_agent.py` — new, accepted and rejected values.
- `clients/python/tests/unit/test_client.py` — check the header of a `send`.
- `clients/python/tests/unit/django/test_backend.py` — check the header of a backend send.

## CI Checks
- `clients/python`: `make clients-python-checks` (CI job: `clients_python_checks`)

## Notes
- No change to `src/`, the changelog, the version, the docs or the guide.
- Merge before the `pidgey-client-python-v0.1.0` tag is pushed. The tag goes on a `main` commit that includes this change, not on the merge commit of the #355 release PR.
- Releasing is out of scope.
