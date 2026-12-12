# Generated OpenAPI types and contract test

Generate and commit the typed view of the `/v1` contract (library.md > OpenAPI document, development.md > Generated module).

- Generate `src/pidgey_client/_types_v1.py` from `source/openapi/v1.json` with `datamodel-code-generator` and the decided flags: `--input-file-type openapi`, `--output-model-type typing.TypedDict`, `--formatters ruff-check ruff-format`, `--disable-timestamp`, `--target-python-version 3.11`. It must contain `SendMessageRequest`, `SendMessageResponse`, `SmtpReply` and the error envelope (class names as generated). Run it in the `clients_python` service and commit the output unchanged. It must pass ruff and strict mypy as is, with standard-library imports only.
- Put the generator invocation in one place so the test and the docs share it, for example a constant argument list in `tests/unit/test_contract.py` and the same command in python.md (step 09).
- `tests/unit/test_contract.py`:
  - **Up to date:** run the generator into a temporary file with the same arguments and assert it equals the committed module byte for byte.
  - **Contract:** load `source/openapi/v1.json` (path resolved from the test file: `parents[...]/source/openapi/v1.json`) and validate with `jsonschema` (Draft 2020-12, resolving `$ref`s against the document): (a) the request bodies `send` puts on the wire, as recorded by the local server in step 07's tests (text only, html only, both, and non-ASCII); (b) every shared response fixture (success, each error envelope used in the tests) against the matching response schema.
  - Keep the shared response fixtures in one module (e.g. `tests/support/fixtures.py`) used by both the contract test and the client tests.
- `SendResult` (in `_client.py` or a small `_results.py`): a `TypedDict` extending `SendMessageResponse` with `replayed: bool`. `PidgeyError.smtp` is typed with the generated `SmtpReply`.

## Files to Change
- `clients/python/src/pidgey_client/_types_v1.py` — new, generated, committed.
- `clients/python/tests/unit/test_contract.py` — new: up-to-date and contract tests.
- `clients/python/tests/support/fixtures.py` — new: shared response fixtures.
