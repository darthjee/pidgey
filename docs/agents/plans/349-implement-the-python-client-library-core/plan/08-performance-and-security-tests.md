# Performance and security test suite

Cover every performance and security case of testing.md > Tests, against the local server that counts accepted TCP connections. Fix the implementation wherever a case fails.

- `repr(client)`, `vars(client)`, and the `str` / `repr` of a `PidgeyError` of each code never contain the token.
- `pickle.dumps(client)` on every protocol, `copy.copy` and `copy.deepcopy` of the client raise `TypeError`, and so do the same calls on a `_Secret`.
- For a connect failure, a read timeout and a malformed body:
  - `__cause__` has the original type and message;
  - every exception of the chain (`__cause__` and `__context__`, recursively) has `__traceback__ is None`;
  - the `PidgeyError`'s own `__context__` is `None`.
- **No frame holds the token:** for each failure above, plus a `CLIENT_CONFIGURATION` from a bad `base_url`, walk the `__traceback__` frames of the `PidgeyError` and of the whole chain, and scan every `f_locals` value recursively into `str`, `bytes`, `tuple`, `list` and `dict`. None may contain the token.
- An invalid token (shorter than 16 characters, or with a character outside `[\x21-\x7E]`) is `CLIENT_CONFIGURATION` without the token in the message, and `http.client`'s `Invalid header value` can never fire.
- A server echoing the token in an error body and in a 2xx body gives `[redacted]` in `message`, `details`, `smtp`, `body` and the result, for each form: verbatim, JSON-escaped, JSON-escaped with `\/`, and URL-encoded in both hex cases.
- A drip slower in total than `timeout` (each pause shorter than it) ends the attempt at about `timeout`. Assert an upper bound only.
- A body over 64 KiB, chunked and with `Content-Length`, gives `INVALID_RESPONSE` and drops the connection. Another case checks `body` cut at 4 KiB without splitting a multi-byte character, with `body_truncated`.
- Two sequential sends share one TCP connection.
- N concurrent threads (e.g. 20) on one client all succeed, and at most 10 idle connections remain.
- After `os.fork()` (POSIX only, skipped elsewhere), the child's send opens a new connection, including when another parent thread held the pool lock at fork time. The child must finish without deadlock: the child reports through a pipe and exits with `os._exit`, and the parent waits with a bounded timeout.
- `Connection: close` and errors drop the connection.
- `close()` from one thread while another sends closes the in-use connection on its return.
- A `Content-Encoding: gzip` response is not decompressed, so it is `INVALID_RESPONSE`.

## Files to Change
- `clients/python/tests/unit/test_security.py` — new: secrecy, frames, redaction, pickling.
- `clients/python/tests/unit/test_performance.py` — new: reuse, concurrency, fork, cap, drip.
- `clients/python/src/pidgey_client/*.py` — fixes any case reveals.
