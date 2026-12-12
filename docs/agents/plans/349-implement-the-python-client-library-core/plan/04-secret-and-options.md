# Token secret and option validation

Implement `_Secret` and every constructor check (library.md > Surface, Cleartext rule, Token secrecy).

- `_Secret` (`__slots__`):
  - holds the stripped token;
  - `__repr__` / `__str__` return `'[redacted]'`;
  - has no value-exposing `__eq__` / `__hash__`;
  - `__reduce__`, `__reduce_ex__`, `__copy__` and `__deepcopy__` raise `TypeError`;
  - `is_valid()` checks `[\x21-\x7E]{16,}` after stripping, and the constructor never raises;
  - has an accessor used only to build the header inline;
  - its **redaction forms**, computed once (longest first, duplicates dropped), are the raw token, `json.dumps(token)[1:-1]`, that form with `/` written as `\/`, and `urllib.parse.quote(token, safe="")` in upper- and lower-case hex;
  - `redact(text)` replaces each form with `[redacted]`.
- `_options.py`, every failure a `PidgeyError` `CLIENT_CONFIGURATION` whose message names the reason and never contains the token or the URL:
  - `base_url`: `http` or `https`, a host, no userinfo, no query or fragment, a valid port (`urlsplit(...).port` raising `ValueError` is refused); a trailing slash is dropped and a path prefix kept; the endpoint is `<base_url>/v1/messages`.
  - **Cleartext rule** on `urlsplit(base_url).hostname`, lower-cased and without brackets, with no DNS lookup:
    - exempt: `localhost`, IPv4 in `127.0.0.0/8` as parsed by `ipaddress.ip_address`, and `::1`;
    - everything else needs `allow_insecure_http=True`, including `localhost.`, `*.localhost`, `::ffff:127.0.0.1`, `0.0.0.0` and `127.1`.
  - `allow_insecure_http` and `retry_ambiguous` must be exactly `bool`.
  - `max_retries` must be a non-negative `int` and not a `bool`.
  - `retry_delay` must be a finite, non-negative `int` or `float` and not a `bool`.
  - `timeout` must be a finite, positive `int` or `float` and not a `bool`.
  - `total_timeout` must be `None` or a finite, positive `int` or `float` and not a `bool`.
  - `idempotency_key` (checked in `send`) must be `[\x21-\x7E]{1,255}` and is never echoed.
  - Message fields must be `str` or `None`.
- Tests (`tests/unit/test_options.py`, `tests/unit/test_secret.py`):
  - every refusal and acceptance above, including the full exempt / non-exempt host set and `True` refused as an `int`;
  - the token never appears in any message;
  - each redaction form, using a token holding `"`, `\`, `/`, `+` and `%`;
  - `_Secret` refuses copy and pickle on every protocol.

## Files to Change
- `clients/python/src/pidgey_client/_secret.py` — new.
- `clients/python/src/pidgey_client/_options.py` — new.
- `clients/python/tests/unit/test_secret.py` — new.
- `clients/python/tests/unit/test_options.py` — new.
