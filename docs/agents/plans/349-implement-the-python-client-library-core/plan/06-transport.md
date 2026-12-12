# Transport: one attempt over http.client

Implement one HTTP attempt with a single deadline (library.md > Timeouts and redirects, Response body cap; errors-and-retry.md > Failure classification phases).

- Input: the pool, the secret, host/port/path, the body bytes, the extra headers and an absolute deadline (`time.monotonic()` + `min(timeout, total_timeout remaining)`).
- Phases, each with the socket timeout reset to the time remaining:
  1. **Connect** (`conn.connect()` via `socket.create_connection`, plus the TLS handshake). A failure here is phase `connect`.
  2. **Request:**
     - `putrequest("POST", path, skip_accept_encoding=True)`;
     - headers via `putheader`: `Authorization` built inline as `"Bearer " + secret.value()`, never assigned to a name; `Content-Type` and `Accept` as `application/json`; `Accept-Encoding: identity`; `User-Agent: pidgey-client-python/<__version__>`; `Idempotency-Key`;
     - `endheaders(body)`, then `getresponse()`.
     A failure here is phase `request`. That includes `RemoteDisconnected`, `HTTPException` (bad status line, too many headers or a line too long) and timeouts.
  3. **Body read:** if `Content-Length` > 64 KiB, fail as over cap without reading. Otherwise read in a loop, resetting the socket timeout to the time remaining before **every** `recv` (so a drip cannot stretch the attempt), up to 64 KiB + 1 bytes. More means over cap. A failure here is also phase `request`, which makes it ambiguous.
- No redirect is ever followed (`http.client` never does). The 3xx is returned as a normal outcome for step 07 to classify.
- Return either a **response outcome** (status, headers, raw bytes, `over_cap`) or a **failure outcome** (`phase`, the original exception). Catch only `Exception`: `KeyboardInterrupt` and `SystemExit` propagate. On any failure, over-cap body, `Connection: close` or unread body, close and drop the connection; otherwise return it to the pool.
- The transport never raises `PidgeyError` and never builds a message. The failure is handed back so the client raises it outside this frame and outside the `except` block.
- Tests (`tests/unit/test_transport.py`, against the step-01 server):
  - phases for refused port, TLS verification failure, drop after request, stall, drip and bad status line;
  - `Content-Length` over cap, and a chunked body over cap;
  - `Connection: close` drops the connection;
  - the stale-idle-close probe followed by a successful send;
  - the deadline holding against a drip, checked with an upper bound only.

## Files to Change
- `clients/python/src/pidgey_client/_transport.py` — new.
- `clients/python/tests/unit/test_transport.py` — new.
