# Library: Performance and security

Replace the **Pending decision** (#283) marker in
`docs/agents/specs/python-client/library.md > Performance and security` with the issue's
topics 1–3 and the proxy rule of topic 8, keeping the existing context paragraphs (Node
behaviour, `http.client` not thread-safe, constraints handed on) above the decision:

- **Token secrecy:** the `_Secret` wrapper; `repr(client)` showing only `base_url`; the client not
  picklable (`__reduce__` raises `TypeError`); no message containing the token, and why
  `putheader`'s `Invalid header value %r` cannot fire; cause chained as
  `original.with_traceback(None)` (type and message kept, `http.client` frames dropped);
  redaction with `[redacted]` before the cut and the parse; no logging and no `debuglevel` in the
  core; no environment fallback for `token`.
- **Connections:** the lock-protected LIFO pool of idle connections (lock never held across I/O;
  at most 10 idle, not configurable in v1; no cap on in-use connections); when a connection is
  returned or dropped; the stale check on take; the PID check for `fork()`; `close()` semantics;
  the README thread-safety statement.
- **Response body cap:** 64 KiB read (cap + 1 to detect), `Content-Length` over the cap fails
  without reading, connection dropped; invalid UTF-8 replaced; `body` cut to 4 KiB of UTF-8
  without splitting a character, `body_truncated`; `http.client` header limits; no decompression.
- **Proxies:** not supported in v1; `HTTP(S)_PROXY` ignored.
- **Rejected:** every rejected alternative of topics 1–3 with its reason.

Also update the **Connections** bullet of `## Surface` ("How connections are kept and shared across
threads is #283's") to link to the decision instead.

## Files to Change
- `docs/agents/specs/python-client/library.md` — `## Performance and security` decision; the
  `## Surface` **Connections** bullet.
