# Issue: Enhance the Python client specs: performance and security

## Description

Enhancement sub-issue of epic #271: decide **the performance and security considerations** for the Python client and record the decisions in its specs.

- Parent epic: #271 ("Create and publish a Python client for Pidgey").
- Depends on: the *Write the Python client specs* sub-issue of #271 (merged).
- Docs only: edits `docs/agents/specs/python-client/library.md`, `django.md` and `testing.md`, and removes the two #283 rows from the pending table of the hub `docs/agents/specs/python-client.md`. No code, CI or agent change.
- Owner: `product-owner`, reviewed by `security`.

## Problem

The Python client handles a Bearer API token and talks to a remote service; the Django backend runs inside the request handling of a web app (gunicorn workers in Majora). Two **Pending decision** markers are still open:

- `library.md > Performance and security`: how the client keeps the token out of logs, `repr()` and exception messages, reuses connections, caps response bodies, and behaves when one client is shared across threads.
- `django.md > Security and performance`: where the backend reads the token from, how it is kept out of Django's debug and error reports, and whether the backend reuses one client across `send_messages` calls.

Timeouts, redirects, the cleartext rule and TLS are already decided in `library.md` and are not reopened.

## Expected Behavior

- Both #283 markers are replaced by the decisions below, each with its **Rejected** alternatives and reasons (as `docs/agents/clients.md` does for the Node client).
- The Django settings table names `PIDGEY_TOKEN`, and the "token override is #283's" note is resolved.
- `packaging.md > HTTP layer` (connection reuse row) and `errors-and-retry.md` (the body cap and `body` / `body_truncated` "#283's" notes, cause chaining) point to the decisions instead of #283.
- `testing.md` lists the new required test cases.
- The hub `docs/agents/specs/python-client.md` no longer lists a #283 pending decision, and its constraints paragraph records #283 as decided.
- `security` has reviewed the spec diff; each finding is applied or recorded as rejected.

## Solution

Proposed outcome for the two **Pending decision** markers owned by #283
(`library.md > Performance and security`, `django.md > Security and performance`). Constraints
already handed down and respected: no kept socket shared across `fork()`; the body cap is the one
`errors-and-retry.md > Failure classification` refers to; `repr(PidgeyError)` never shows `body`;
a chained `__cause__` must not carry the token; a kept `http.client` connection is not
thread-safe.

#### 1. Token secrecy (library)

- **Wrapped secret.** The token is validated, then kept only inside a private `_Secret` wrapper
  (`__slots__`, `__repr__`/`__str__` return `'[redacted]'`, no `__eq__`/`__hash__` exposing the
  value). `vars(client)`, `repr(client)`, debuggers and frame-local capture of the client's own
  frames see the wrapper, never the value. The raw `Bearer <token>` string is built only at the
  `putheader` call in the transport module.
- **`repr(client)`** is `PidgeyClient(base_url='https://pidgey.example.com')`: the validated
  `base_url` (userinfo is already refused, so it holds no secret) and nothing else.
- **Not picklable.** `PidgeyClient.__reduce__` raises `TypeError`, so a client never lands in a
  Celery/multiprocessing payload with its token. (`PidgeyError` stays picklable; it never holds
  the token.)
- **Exception messages.** No message the client builds contains the token (already decided for
  `CLIENT_CONFIGURATION`; extended to every code). `http.client`'s own `putheader` error
  (`Invalid header value %r`) cannot fire, because the token is validated as `[\x21-\x7E]+` at
  construction; a test pins this.
- **Cause chaining without frames.** A `NETWORK_ERROR` / `INVALID_RESPONSE` built from a Python
  exception is raised `from original.with_traceback(None)`: `__cause__` keeps the original's type
  and message (the decided cause chaining), but not its `http.client` frames, whose locals hold the
  `Authorization` header and which Sentry or Django's debug page would capture. Rejected: keeping
  the frames and relying on reporters' scrubbing (not every reporter scrubs, and the header is in
  positional locals such as `values`); `raise ... from None` (drops the decided cause chaining).
- **Redaction of responses (parity).** The token is replaced with `[redacted]` in the whole
  response text **before** the cut and before the JSON parse, so it is absent from `message`,
  `details`, `smtp`, `body` and the success result.
- **No logging in the core library.** The library emits no log records and never turns on
  `http.client`'s `debuglevel` (which prints headers to stdout). Logging stays the caller's
  (and the Django backend's, already decided without the token).
- **No environment fallback in the library.** `token` stays a required argument (parity with the
  Node library; environment reading is a CLI/application concern).
- **Rejected:** keeping the token as a plain `str` attribute (shows in `vars()`, frame locals,
  pickles); a custom `__repr__` only (does not cover `vars()` or pickling); logging a masked
  token prefix (no consumer, and a prefix narrows guessing).

#### 2. Connection reuse and thread-safety (library)

- **A small, lock-protected pool of idle connections per client** (the `urllib3` model):
  - `send` takes an idle connection (LIFO) under a `threading.Lock`, or opens a new one when
    none is idle; the lock is held only to take/return, **never across I/O**, so concurrent sends
    on one client run in parallel on distinct connections.
  - After a response fully read with no `Connection: close`, the connection goes back to the pool;
    after any error, an over-cap body, an unread body or `Connection: close`, it is closed and
    dropped.
  - At most **10 idle** connections are kept (extra ones are closed on return); not configurable
    in v1 (an option can be added later without a breaking change). There is no cap on in-use
    connections: concurrency is bounded by the caller's threads.
  - The stale keep-alive check already decided runs on each connection taken from the pool.
- **Fork safety.** The pool records `os.getpid()`; when a `send` runs in a different PID, the
  inherited idle connections are dropped (references discarded, not shut down, so the parent's
  sockets are untouched) and the pool starts empty. This covers gunicorn `--preload`,
  multiprocessing and Celery prefork without `os.register_at_fork`.
- **`close()`** closes every idle connection and marks connections in use to be closed when
  returned; the client stays usable (already decided).
- **Thread-safety statement (README):** one `PidgeyClient` may be shared freely across threads;
  it keeps no per-call state.
- **Rejected:** one connection behind a lock (serialises sends: one slow SMTP send blocks every
  other thread for up to the timeout); a connection per thread via `threading.local` (connections
  of dead threads leak until GC, `close()` cannot reach other threads' connections); no reuse
  (a TCP + TLS handshake per message, the cost this is meant to avoid); `os.register_at_fork`
  hooks (global state per client, and a PID check is simpler and equally correct).

#### 3. Response body cap (library)

- **Parity with Node:** at most **64 KiB** of response bytes are read. The client reads up to
  64 KiB + 1 byte; more means over the cap → `INVALID_RESPONSE` (`possibly_sent` per the existing
  table), the rest is not read, and the connection is dropped. A `Content-Length` above the cap
  fails the same way without reading the body.
- Invalid UTF-8 is decoded with replacement; the token is redacted (topic 1); then the text is
  parsed. `body` keeps the redacted text cut to **4 KiB of UTF-8 without splitting a character**,
  and `body_truncated` says whether it was cut (parity).
- Response headers are bounded by `http.client`'s own limits (65 536 bytes per line, 100 headers);
  a violation is `INVALID_RESPONSE`.
- `Accept-Encoding: identity` is sent; a response carrying a `Content-Encoding` anyway is read
  as raw bytes (it fails the JSON parse → `INVALID_RESPONSE`), never decompressed (no
  decompression bomb).
- **Rejected:** no cap (a misbehaving proxy can exhaust worker memory); a configurable cap (no
  consumer; Pidgey's bodies are small).

#### 4. Django: token source

- **Setting `PIDGEY_TOKEN`**, required, completing the flat `PIDGEY_*` table.
- **No environment fallback inside the backend.** The project's settings module reads the
  environment (`PIDGEY_TOKEN = os.environ["PIDGEY_TOKEN"]`), as Django projects do for every
  secret; the README shows it.
- **Keyword override** `get_connection(token=...)`, like the other overrides.
- **Rejected:** reading `os.environ` in the backend (two sources of truth, hidden from
  `diffsettings`); a `PIDGEY_TOKEN_FILE` setting (no consumer; can be added later).

#### 5. Django: debug and error reports

- Django's `SafeExceptionReporterFilter` hides every setting whose name matches
  `API|TOKEN|KEY|SECRET|PASS|SIGNATURE`, so `PIDGEY_TOKEN` is masked in the debug page and the
  admin error mails with no extra configuration. A test pins it
  (`get_safe_settings()["PIDGEY_TOKEN"]` is the cleansed substitute).
- The backend's `__init__` is decorated with `@sensitive_variables("token")`, because the keyword
  override arrives as a local named `token`; every other frame holds only the `_Secret` wrapper
  (topic 1).
- The backend never stores the raw token; `repr(backend)` shows no option values.
- **Rejected:** a custom `DEFAULT_EXCEPTION_REPORTER_FILTER` (projects own that setting).

#### 6. Django: client reuse

- Django builds a **new backend per `send_mail`** (`get_connection()` each time), so a client per
  backend instance would pay a TCP + TLS handshake per email.
- **Decision:** a **process-wide cache of clients keyed by the resolved options** (base URL,
  a SHA-256 digest of the token, timeouts, retry options; the raw token is never a dict key, so
  it does not show in a dump of the cache). Backend instances with the same configuration share one
  `PidgeyClient`, whose pool is thread-safe and fork-safe (topic 2). The cache is guarded by a
  lock; a configuration change (e.g. `override_settings` in tests) resolves to a different key and
  a new client.
- `open()` returns `False` and `close()` does nothing to the shared client (connections outlive a
  single `send_messages`, which is the point); idle connections are capped by the pool (10).
- **Rejected:** one client per backend instance (no reuse between `send_mail` calls); one
  client per `send_messages` (same); a single global client ignoring options (breaks
  `override_settings` and per-call overrides).

#### 7. Security review

- `product-owner` writes the spec changes; the `security` agent reviews the spec diff before the
  PR is opened for merge. Every finding is either applied or recorded under **Rejected** with the
  reason. The PR description says the review happened and lists its findings.

#### 8. Scope boundaries

- In scope: the two #283 markers in `library.md` and `django.md`, the two #283 rows of the hub's
  pending table, and the test cases this adds to `testing.md`.
- Also stated (v1): **proxies are not supported** and `HTTP(S)_PROXY` is ignored (`http.client`
  does not read it), so the token never goes to a proxy the environment silently injects. A proxy
  option can be added later.
- Out of scope: token rotation, mTLS / client certificates, an `ssl_context` option (already
  deferred), request signing, rate limiting on the client side.

#### 9. Alternatives

Recorded per topic above under **Rejected**, in the same style as `docs/agents/clients.md`.

#### 10. Edge cases

- `close()` from one thread while another sends: the in-use connection is closed on return.
- A send after `fork()` with idle connections inherited: dropped, fresh connection.
- A server echoing the token in an error body: redacted before parse and cut.
- A response larger than the cap, chunked or with `Content-Length`: `INVALID_RESPONSE`,
  connection dropped.
- A 3xx (already decided): `INVALID_RESPONSE`, no redirect, token goes nowhere else.

#### 11. Backward compatibility

None: nothing has shipped. The later additions named above (pool size option, proxy option,
`ssl_context`, token file) are additive.

#### 12. Testing strategy (added to `testing.md`)

Library:
- `repr(client)`, `str`/`repr` of each `PidgeyError` code, and `vars(client)` never contain the token.
- `pickle.dumps(client)` raises `TypeError`.
- A connect / read failure: `__cause__` has the original type and message and
  `__cause__.__traceback__ is None`.
- A server echoing the token in an error body and in a 2xx body: `[redacted]` everywhere.
- Body over 64 KiB (chunked and with `Content-Length`) → `INVALID_RESPONSE`, connection dropped;
  `body` cut at 4 KiB without splitting a multi-byte character; `body_truncated`.
- Two sequential sends reuse one TCP connection (the test server counts connections).
- N concurrent threads on one client all succeed; idle connections afterwards ≤ 10.
- After `os.fork()` (POSIX only), the child's send opens a new connection.
- `Connection: close` and errors drop the connection.

Django:
- Missing `PIDGEY_TOKEN` → `ImproperlyConfigured`; `get_connection(token=...)` overrides.
- `PIDGEY_TOKEN` is cleansed by `SafeExceptionReporterFilter`.
- Two `send_mail` calls with the same settings share one client (one TCP connection);
  `override_settings` yields a different client.
