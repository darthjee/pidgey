# Library argument
Add `integration: str | None = None` to `PidgeyClient.send` and pass it to `build_body` after `html`. `build_body` already omits `None` and refuses a non-`str`, so no new validation. Update the docstring. `_retry.py` already never retries `UNKNOWN_INTEGRATION`.

Tests: the field is sent when given; without it the body is byte-identical to today's; `""` is forwarded; a non-`str` is refused before any request; retries repeat the same body with the field; a `422 UNKNOWN_INTEGRATION` is not retried, also with `retry_ambiguous=True`; a request with the field validates against the OpenAPI document.

## Files to Change
- `clients/python/src/pidgey_client/_client.py` — the new argument
- `clients/python/tests/support/fixtures.py` — add `(422, "UNKNOWN_INTEGRATION", False)` to `ERROR_CASES`
- `clients/python/tests/unit/test_client.py`, `test_client_retry.py`, `test_contract.py` — the cases above
