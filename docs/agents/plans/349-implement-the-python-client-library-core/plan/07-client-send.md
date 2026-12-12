# PidgeyClient: send, classification, result

Wire everything into the public client (library.md > Surface, Request headers; errors-and-retry.md > Failure classification).

- `PidgeyClient.__init__(*, token, base_url, allow_insecure_http=False, max_retries=2, retry_delay=0.5, retry_ambiguous=False, timeout=30.0, total_timeout=None)`. The first statement is `secret = _Secret(token)`, then `del token`. Validate via step 04, and raise `CLIENT_CONFIGURATION` from the constructor, whose locals hold only the wrapper. Store the options. The retry ones are unused until #350.
- `__repr__` returns `PidgeyClient(base_url='<validated base_url>')`. `__reduce__` raises `TypeError` (so do `copy` / `deepcopy`, through `_Secret` or explicitly).
- `close()`, `__enter__` returning `self`, and `__exit__` calling `close()`. The client stays usable after `close()`.
- `send(*, to, subject, text=None, html=None, idempotency_key=None) -> SendResult`:
  - Check the field types and `idempotency_key` (step 04).
  - Build the body with only the non-`None` fields: `json.dumps(..., ensure_ascii=False).encode("utf-8")`. A `UnicodeEncodeError` (lone surrogate) becomes `CLIENT_CONFIGURATION` with no request sent.
  - `Idempotency-Key` is the caller's key or `str(uuid.uuid4())`, generated once per `send`.
  - Compute the deadline from `time.monotonic()` (through the `time` module), with `total_timeout` cutting it. Run **one** attempt (step 06). Classify the outcome; on a failure, raise the `PidgeyError` **after** leaving any `except` block, using `raise err from original` after `_clear_chain(original)`.
- **Classification** (the full table of errors-and-retry.md, for one attempt):
  - phase `connect` → `NETWORK_ERROR`, `possibly_sent=False`;
  - phase `request` (write, reset, `RemoteDisconnected`, `HTTPException`, timeout while waiting or reading) → `NETWORK_ERROR`, `True`;
  - over cap: `INVALID_RESPONSE`, `True` on 2xx or 5xx, otherwise `False`, with the connection dropped;
  - response text: decode with `errors="replace"`, `secret.redact()` the whole text **before** the parse and the cut, then build `body` cut to 4 KiB of UTF-8 without splitting a character, plus `body_truncated`;
  - any 3xx → `INVALID_RESPONSE`, keeping the status, `False`;
  - non-2xx with the error envelope → the envelope's `code`, `message`, `details` and `smtp`. `possibly_sent` is `True` for `SMTP_TIMEOUT`, `SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE`, any `SMTP_*` on a `504`, and any code on a `500`; otherwise `False`;
  - non-2xx without the envelope → `INVALID_RESPONSE`, keeping the status; `True` for `500`–`599`, otherwise `False`;
  - 2xx whose body is not a JSON object → `INVALID_RESPONSE`, `True`;
  - 2xx JSON object → return it unchanged plus `replayed` (`True` only when `Idempotent-Replayed: true`).
- `__init__.py` exports exactly `PidgeyClient`, `PidgeyError` and `__version__`. Extend the existing version test as needed.
- Tests (`tests/unit/test_client.py`):
  - every classification row, using shared fixtures from step 02;
  - request headers and body as recorded by the server (no `Origin`; the UUID key is the same within one call and differs across calls);
  - a non-ASCII body sent as UTF-8;
  - a lone surrogate gives no request;
  - `total_timeout` cutting the attempt's deadline (upper bound only);
  - the TLS fixture with the CA in `SSL_CERT_FILE` succeeding;
  - the context manager, and `close()` followed by `send()`;
  - `KeyboardInterrupt` propagating unwrapped (raise it from a monkeypatched transport).
  Feed the recorded request bodies to the step-02 contract test.

## Files to Change
- `clients/python/src/pidgey_client/_client.py` — new.
- `clients/python/src/pidgey_client/__init__.py` — export `PidgeyClient`, `PidgeyError`, `__version__`.
- `clients/python/tests/unit/test_client.py` — new.
- `clients/python/tests/unit/test_contract.py` — consume the recorded request bodies.
