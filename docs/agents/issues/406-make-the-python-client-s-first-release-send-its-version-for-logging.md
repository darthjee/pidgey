# Issue: Make the Python client's first release send its version for logging

**Spec hub:** [docs/agents/specs/client-version-logging.md](docs/agents/specs/client-version-logging.md)

## Description

Epic #401 logs the client type and version of every `POST /v1/messages`, read from `User-Agent`. The Python client has not been released yet (PyPI only has the yanked `0.0.0` placeholder), so its first release can send this data from the start, and no older published Python client will exist without it.

## Current state

- The library has sent `User-Agent: pidgey-client-python/<__version__>` since its core (#349), in `clients/python/src/pidgey_client/_transport.py`.
- `test_request` in `clients/python/tests/unit/test_client.py` expects exactly that header, but nothing checks that the version has the format the server accepts.
- The Django email backend sends through the same library. No test of the backend looks at the header.
- The server reads it in `source/lib/Http/ClientIdentity.php`: the version must match `[0-9]+.[0-9]+.[0-9]+[A-Za-z0-9.+-]*` and have at most 32 characters. The current `0.1.0` passes.
- PyPI only has the yanked `0.0.0`. The release PR of #355 was merged, but no `pidgey-client-python-v*` tag has been pushed, so `0.1.0` is not published.

## Solution

Test-only change:

- Add one shared helper in `clients/python/tests/support/` that asserts a sent `User-Agent` fully matches `pidgey-client-python/<version>`, with `<version>` following the server rule above ([Reading the `User-Agent`](docs/agents/specs/client-version-logging.md#reading-the-user-agent)) and at most 32 characters. Use `[0-9]`, not `\d`.
- Call it from a test of `PidgeyClient.send` and from a test of the Django backend, on the header the local test server received.
- Keep the exact-header assertion of `test_request`.

## Edge cases

- PEP 440 pre-release, post-release, dev and local versions (`0.2.0rc1`, `0.2.0.post1`, `0.2.0+local`) are accepted by the server, so the test accepts them.
- A two-part version (`1.0`), an epoch (`1!1.0.0`) or a version over 32 characters would be logged as `unknown`, so the test rejects them.
- The release tag must be `pidgey-client-python-vX.Y.Z` and match the project version, so a published version already starts with `N.N.N`.

## Alternative solutions

- Checking only `__version__`: rejected, because it would not notice a change to the product name or to how the header is built.
- A fixture shared with the PHPUnit tests: rejected as more machinery than one stable rule needs. PHPUnit already parses a `pidgey-client-python/<version>` header.
- Validating the version at runtime: rejected, because no behaviour change is wanted.

## Release

The release jobs of a tag require the Python checks, so any tagged commit that contains the test is gated by it. The `0.1.0` tag must go on a `main` commit that includes this change, not on the merge commit of the #355 release PR.

## Backward compatibility, performance and security

No impact: only tests change. The header carries no secret or user data.

## Documentation

No change. `docs/agents/clients/python.md` and the Python client guide already describe the header. No changelog entry or version bump.

## Acceptance criteria

- A pytest test fails if the `User-Agent` stops matching the format above.
- A pytest test proves that the Django email backend sends a matching header.
- The first published release is tagged on a commit that has the header and the test.

## Out of scope

- The server log line.
- An `application` option like the Node.js library's.
- Releasing the client.

## Dependencies

None. It does not depend on the server change. It should be merged before the `0.1.0` tag is pushed.
