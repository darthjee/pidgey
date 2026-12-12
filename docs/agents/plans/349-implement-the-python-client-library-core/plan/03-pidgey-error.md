# PidgeyError

Implement the single error class (errors-and-retry.md > Error class and codes).

- `PidgeyError(Exception)` with keyword-only attributes, always set: `code: str`, `message: str`, `possibly_sent: bool = False`, `status_code: int | None`, `details` (`Any | None`), `smtp: SmtpReply | None`, `body: str | None`, `body_truncated: bool`.
- `str(err)` returns `message`. `repr(err)` shows `code` and `message` only, never `body`.
- `__reduce__` so `pickle` round-trips every attribute (Celery / multiprocessing).
- Client-local code constants: `CLIENT_CONFIGURATION`, `NETWORK_ERROR`, `INVALID_RESPONSE`. `code` stays a plain `str`, so unknown API codes pass through unchanged. There is no `ABORTED`.
- `_clear_chain(exc)`: walk `exc` and its `__cause__` / `__context__` recursively, with a visited set against cycles, and set every `__traceback__` to `None`. Step 07 uses it before `raise PidgeyError(...) from original` **outside** the `except` block, so the `PidgeyError`'s own `__context__` is `None`.
- Tests (`tests/unit/test_errors.py`): attributes and defaults, `str` / `repr` (no `body`), the pickle round trip on every protocol, `_clear_chain` on a chain with a cycle, and an unknown code passing through.

## Files to Change
- `clients/python/src/pidgey_client/_errors.py` — new.
- `clients/python/tests/unit/test_errors.py` — new.
