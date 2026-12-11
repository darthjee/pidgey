# Cross-references, tests and hub

Resolve every remaining open #283 reference and record the new required test cases.

- `errors-and-retry.md`: the `body` and `body_truncated` rows ("the cap, redaction and cut are
  #283's") link to `library.md#performance-and-security` as decided; the cause-chaining bullet
  states that the cause is chained without its traceback (`with_traceback(None)`); the "Body over
  the cap" rows name the 64 KiB cap.
- `packaging.md`: the HTTP-layer **Timeouts** row ("capped by #283") names the 64 KiB cap; the
  **Connection reuse** row states the lock-protected pool; the stale-connection paragraph's "How a
  connection is kept is #283's" and the **Connection reuse and safety** (#283) constraint point to
  the decision (decided by #283).
- `testing.md > Tests`: add the library and Django cases of the issue's topic 12 (token absent from
  `repr`/`str`/`vars`; client not picklable; cause without traceback; token redacted in error and
  2xx bodies; body over 64 KiB chunked and with `Content-Length`; 4 KiB cut without splitting a
  character; one TCP connection for two sends; N threads on one client, ≤ 10 idle after; new
  connection after `os.fork()` (POSIX only); `Connection: close` and errors drop the connection;
  missing `PIDGEY_TOKEN` → `ImproperlyConfigured`; `token` override; `PIDGEY_TOKEN` cleansed by
  `SafeExceptionReporterFilter`; two `send_mail` calls share one client; `override_settings` gives
  another).
- Hub `docs/agents/specs/python-client.md`: remove the two #283 rows of the pending table; rewrite
  the constraints paragraph so #283 is recorded as decided (with links to both sections), in the
  same style as #279–#282.

## Files to Change
- `docs/agents/specs/python-client/errors-and-retry.md` — `body` / `body_truncated` rows, cause
  chaining, body-cap rows.
- `docs/agents/specs/python-client/packaging.md` — HTTP-layer table rows, stale-connection
  paragraph, constraints list.
- `docs/agents/specs/python-client/testing.md` — new required cases.
- `docs/agents/specs/python-client.md` — pending table and constraints paragraph.
