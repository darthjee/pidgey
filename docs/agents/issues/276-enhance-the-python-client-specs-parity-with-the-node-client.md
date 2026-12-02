# Issue: Enhance the Python client specs: parity with the Node client

## Description

Enhancement sub-issue of epic #271: decide **the parity with the Node client** for the Python client and record the decision in its specs.

- Parent epic: #271 ("Create and publish a Python client for Pidgey").
- Depends on: the *Write the Python client specs* sub-issue of #271.
- Docs only: edits the spec files under `docs/agents/specs/python-client/` and replaces only this sub-issue's **Pending decision** markers in the hub `docs/agents/specs/python-client.md`. No code, CI or agent change.
- Owner: `product-owner`.

## Problem

The Node client (`docs/agents/clients/nodejs.md`) defines a contract the Python client should follow where it makes sense: `PidgeyError` (`statusCode`, `code`, `message`, `details`, `smtp`, `possiblySent`) and its client-local codes, failure classification, the retry policy and `Idempotency-Key` per `send()`, the cleartext-transport rule, timeouts, redirects not followed, the v1 field whitelist, forward compatibility, and the OpenAPI document (generated types and a contract spec). None of that is decided for Python yet.

## Expected Behavior

- The specs define the Python client's public surface: constructor options, `send` signature and result, the error class(es) and codes, retry policy and idempotency, cleartext rule, timeout and redirect behaviour.
- Python naming (`snake_case`) and idioms are used; every deliberate deviation from the Node client is listed with its reason.
- The specs state how the OpenAPI document is used (generated vs. hand-written types/dataclasses, contract test against `GET /v1/openapi.json`).
- The hub `docs/agents/specs/python-client.md` no longer lists a pending decision for this topic.
- Rejected alternatives are recorded with the reason (as `docs/agents/clients.md` does for the Node client).

## Solution

Walk `docs/agents/clients/nodejs.md` section by section and decide keep / adapt / drop for Python; the decisions are below. Apply them to the specs:

- `docs/agents/specs/python-client/library.md`: replace the **Pending decision** markers of *Surface*, *Request headers*, *Timeouts and redirects*, *Cleartext rule* and *OpenAPI document* with the decisions, each with its reason and rejected alternatives. Add the deviations table.
- `docs/agents/specs/python-client/errors-and-retry.md`: replace the markers of *Error class and codes*, *Failure classification* and *Retry policy and Idempotency-Key*.
- `docs/agents/specs/python-client/packaging.md`: in *Constraints handed on* and *Edge cases*, point the items handed to #276 (TLS / `ssl_context`, stale keep-alive, several addresses) at their decisions instead of at #276.
- `docs/agents/specs/python-client.md`: drop the eight #276 rows of the *Pending decisions* table; mention the decisions handed on below.
- Constraints for other open sub-issues are recorded where those issues will find them (the owning marker's file), not decided here: the `fork()` / connection sharing and body cap (#283), the required test cases (#279), the generator and `jsonschema` in the dev group (#280), `total_timeout` as a Django setting (#277).

Parity with `docs/agents/clients/nodejs.md` is the default; every deviation is listed in [Deviations from the Node client](#deviations-from-the-node-client) with its reason. Names are `snake_case`, durations are in **seconds** (`float`), as Python's `socket` and `http.client` use.

### Surface (`library.md > Surface`)

- **Exports:** `PidgeyClient`, `PidgeyError` and `__version__` (a string literal kept equal to `pyproject.toml` by a test, the counterpart of Node's `VERSION`), and nothing else public.
- **Constructor**, every argument keyword-only (so `token` and `base_url` cannot be swapped): `PidgeyClient(*, token, base_url, allow_insecure_http=False, max_retries=2, retry_delay=0.5, retry_ambiguous=False, timeout=30.0, total_timeout=None)`. It validates at once and raises `PidgeyError` `CLIENT_CONFIGURATION` before any request; the message never includes the token or the URL.

  | Option | Default | Valid |
  | --- | --- | --- |
  | `token` | required | A `str`; surrounding whitespace is stripped; the rest is non-empty visible ASCII (`[\x21-\x7E]+`). Why: `http.client` encodes header values as Latin-1 and rejects CR/LF, so a bad token would otherwise fail mid-request. |
  | `base_url` | required | `http` or `https` scheme, a host, no userinfo (`user:pass@`), no query or fragment, a valid port. The endpoint is `<base_url>/v1/messages`; a trailing slash is dropped and a path prefix kept. Userinfo is refused (Node's `fetch` refuses it too) and never echoed. |
  | `allow_insecure_http` | `False` | A `bool` (exactly; `1` is refused). |
  | `max_retries` | `2` | A non-negative `int`, not a `bool`. |
  | `retry_delay` | `0.5` | A finite, non-negative `int` or `float` (seconds), not a `bool`. |
  | `retry_ambiguous` | `False` | A `bool`. |
  | `timeout` | `30.0` | A finite, positive `int` or `float` (seconds), not a `bool`. |
| `total_timeout` | `None` | `None` (unbounded) or a finite, positive `int` or `float` (seconds), not a `bool`. See [Timeouts and redirects](#timeouts-and-redirects-librarymd--timeouts-and-redirects). |

- **`send(*, to, subject, text=None, html=None, idempotency_key=None)`**: keyword arguments, not a dict. Why: the v1 whitelist becomes the signature (an unknown field is a `TypeError` from Python itself, IDEs and type checkers see the fields), and supporting a new API field is a client release anyway. `None` means "not sent". Each message field must be a `str` or `None`, otherwise `CLIENT_CONFIGURATION` (a type check, not one of the API's value rules: the API stays the only validator, as in Node; lengths, address syntax, "at least one of `text`/`html`" and empty strings are left to it). A missing or unknown keyword argument is Python's own `TypeError`: a call-site bug, not a send failure.
- **Result:** a `dict`, the success body unchanged plus `replayed` (`True` only with `Idempotent-Replayed: true`), typed as the `SendResult` `TypedDict`. Why: a field the API adds reaches the consumer without a client release, as in Node.
- **Connections:** `close()` closes any kept connection, and the client is a context manager (`with PidgeyClient(...) as client:`); after `close()` the client stays usable and the next `send` reconnects. How connections are kept and shared across threads is #283's.
- **TLS:** `ssl.create_default_context()`, verification always on. No `ssl_context` option and no verify-off switch in v1: a private CA is covered by OpenSSL's `SSL_CERT_FILE` / `SSL_CERT_DIR`, which the default context honours (the README says so). An `ssl_context` option can be added later without a breaking change.
- **Rejected:** a `send(message: dict)` signature (untyped; the dict whitelist is what kwargs already give); a frozen dataclass result (it drops fields the API adds, or needs a `raw` escape hatch); positional constructor arguments; `ValueError`/`TypeError` for bad option values (the classification would stop being total: one `except PidgeyError` would no longer cover configuration); a `verify=False` option (a footgun with no consumer).

### Request headers (`library.md > Request headers`)

- `Authorization: Bearer <token>`, `Content-Type: application/json`, `Accept: application/json`, no `Origin`. `Host`, `Content-Length` and `Accept-Encoding: identity` are added by `http.client` (no compressed responses to decode).
- `Idempotency-Key` on **every** call: the caller's `idempotency_key` (`[\x21-\x7E]{1,255}`, else `CLIENT_CONFIGURATION`, never echoed) or `str(uuid.uuid4())`, generated once per `send` and reused by every attempt of that call.
- `User-Agent: pidgey-client-python/<__version__>`, not configurable. Deviation: Node sends undici's default (`node`). Why: it lets Pidgey's logs tell the clients apart; it reveals only the client version.
- **Body:** `json.dumps(..., ensure_ascii=False)` encoded as UTF-8. Why: with the default `ensure_ascii=True` a non-ASCII character becomes a 6-byte `\uXXXX` escape (2 × 6 bytes outside the BMP), so a Portuguese or CJK body would hit the 1 MiB `413` much earlier than the same message from Node. A `str` with lone surrogates cannot be encoded: `CLIENT_CONFIGURATION`, no request.

### Timeouts and redirects (`library.md > Timeouts and redirects`)

- **One per-attempt deadline**, `timeout` (default 30 s, parity), covering connect, write, response headers and body read: the socket timeout is reset to the time remaining before each phase. A separate connect timeout is not added (parity; it can be added later without a breaking change).
- **Several addresses:** `socket.create_connection` tries each resolved address in turn with the remaining time, so a black-holed first address (typically IPv6) can use up the whole attempt. Accepted and stated in the README; such a failure is a connect failure, so it is not sent and is retried.
- **Whole-call bound:** an optional `total_timeout` (seconds, default `None`, so the defaults stay Node's). When set, it bounds the whole `send`: each attempt's deadline is `min(timeout, time remaining)`, and no backoff wait or new attempt starts if the time remaining cannot cover the wait (the last error is then raised, as when the retries run out). An attempt cut short by `total_timeout` is classified like a per-attempt timeout (by the phase rule). Worst case with the defaults and no `total_timeout`: about 91.5 s (3 × 30 s plus 0.5 s and 1 s of backoff), stated in the README with an example that fits under gunicorn's default 30 s worker timeout (`timeout=10, total_timeout=25`). Deviation: Node has no such option and rejected a `deadlineMs` because it duplicated `AbortSignal.timeout()`; sync Python has no `AbortSignal`, so the option is the only way to bound a call. The Django backend (#277) may expose it as a setting. **Rejected:** a default total bound (a deviation from Node's defaults that would turn slow but legitimate SMTP sends into ambiguous errors); a per-call `send(timeout=...)` override (the bound is a deployment property, set once with the client; it can be added later without a breaking change); strict parity with no bound (no way to fit a call under a web worker's timeout without giving up retries).
- **Redirects:** `http.client` never follows one. Any 3xx is `INVALID_RESPONSE`, keeping `status_code`, with `possibly_sent=False` (parity), so the `POST` is never replayed and the token goes to no other host.
- **Stale keep-alive connection:** before reusing a kept connection, the client checks without blocking whether its socket is readable (`select` with a zero timeout; readable on an idle connection means the server closed it or sent garbage). If it is, the connection is discarded and a fresh one is opened, so the common idle close never becomes an ambiguous error. The remaining race (a close that arrives after the check) is classified by the phase rule, which makes it ambiguous. This is the approach of `urllib3`'s `is_connection_dropped`.

### Cleartext rule (`library.md > Cleartext rule`)

Parity. An `http` URL on a non-loopback host needs `allow_insecure_http=True`, otherwise `CLIENT_CONFIGURATION` (naming the reason, not the token or the URL). The check runs on `urllib.parse.urlsplit(base_url).hostname` (lower-cased, brackets removed), with no DNS lookup:

- exempt: `localhost`; any address `ipaddress.ip_address` parses as IPv4 in `127.0.0.0/8`; `::1`;
- not exempt: `localhost.`, `*.localhost`, `::ffff:127.0.0.1`, `0.0.0.0`, and short forms such as `127.1` that `ipaddress` does not parse (this errs on the safe side; Node's URL parser normalises `127.1`, Python's does not).

With `https` the option has no effect. No warning is printed and there is no environment opt-in (parity). **Rejected:** as in Node (silence, a warning only, requiring the opt-in on loopback).

### OpenAPI document (`library.md > OpenAPI document`)

- **Generated types**, parity: `src/pidgey_client/_types_v1.py` is generated from `source/openapi/v1.json` as `typing.TypedDict` classes (`SendMessageRequest`, `SendMessageResponse`, `SmtpReply`, the error envelope) by `datamodel-code-generator` (`--output-model-type typing.TypedDict`, OpenAPI 3.1 input), and **committed**. It is pinned to an exact version in the Poetry development group: the up-to-date check compares the output byte for byte. The module is never edited by hand; a `/v1` document change regenerates it in the same change set. The generated module has only standard-library imports, so the zero-runtime-dependency rule holds.
- The public `SendResult` is `SendMessageResponse` plus `replayed: bool`; `PidgeyError.smtp` is typed `SmtpReply`.
- **Never read at runtime**, as Node.
- **Contract test** (framework is #279's): the request bodies `send` puts on the wire and every shared response fixture validate against the document with `jsonschema` (draft 2020-12, a pinned development dependency); regenerating the types in memory equals the committed module.
- **Rejected:** hand-written types (they drift from the document); generating the whole client (`openapi-python-client` and similar bring runtime dependencies, typically `httpx` and `attrs`, and a generic shape, while the retry and classification are hand-designed); pydantic models (a runtime dependency); no types at all (the package ships `py.typed` if #280 says so, and untyped results would make it useless).

### Error class and codes (`errors-and-retry.md > Error class and codes`)

- **One class**, `PidgeyError(Exception)`, for every failure of `send` and every configuration mistake (parity). Consumers branch on `code`, not on exception types, so the classification stays total and one `except PidgeyError` covers everything.
- **Attributes**, all always set (Python has no "absent" property, so `None` stands for none): `code: str`, `message: str`, `possibly_sent: bool` (default `False`), `status_code: int | None` (the envelope's, else the HTTP status), `details`, `smtp: SmtpReply | None`, `body: str | None` and `body_truncated: bool` (set only when a response text was read; the cap, redaction and cut are #283's). `str(err)` is `message`; `repr(err)` shows `code` and `message` only, never `body`.
- `code` is a plain `str`, not an `Enum`: an unknown code from the API must pass through as received.
- **Client-local codes:** `CLIENT_CONFIGURATION`, `NETWORK_ERROR`, `INVALID_RESPONSE` (as Node). **`ABORTED` is dropped**: the sync API has no cancellation signal. New client-local codes may be added; that is not breaking.
- **Cause chaining:** a `NETWORK_ERROR` or `INVALID_RESPONSE` built from a Python exception is raised `from` it, so `__cause__` keeps the original (`ConnectionRefusedError`, `ssl.SSLCertVerificationError`, `json.JSONDecodeError`, …) for debugging. The original's message must not carry the token (it never sees it; #283 checks).
- **Pickling:** `PidgeyError` survives `pickle` with all its attributes (`__reduce__`). Why: a Django consumer may raise it inside a Celery task or a multiprocessing worker, where an exception with keyword-only constructor arguments fails to unpickle and hides the real error.
- **Interrupts:** `KeyboardInterrupt`, `SystemExit` and other `BaseException`s that are not `Exception`s propagate unwrapped, at any phase or during the backoff. Delivery is then unknown, as for any interrupted call; the README says so.
- **Rejected:** an exception hierarchy (`PidgeyAPIError`, `PidgeyNetworkError`, …): it duplicates `code`, and code-based branching is what the Node client, the CLI and the docs already teach. Subclasses can be added later without breaking `except PidgeyError`.

### Failure classification (`errors-and-retry.md > Failure classification`)

`possibly_sent` follows Node's table, with the transport rule replaced by the **phase rule** of the `http.client` layer, which is more precise than Node's cause-code heuristic:

| Outcome | Code | `possibly_sent` |
| --- | --- | --- |
| Failure in `connect()`: DNS (`socket.gaierror`), refused, unreachable or another `OSError`, connect timeout, TLS handshake or certificate failure (`ssl.SSLError`, `ssl.SSLCertVerificationError`) | `NETWORK_ERROR` | `False` |
| Failure from `request()` on: write error, reset, `http.client.RemoteDisconnected`, `http.client.HTTPException` (bad status line, bad headers), a timeout while writing or waiting for or reading the response | `NETWORK_ERROR` | `True` |
| Envelope on a non-2xx | the envelope's `code` | `True` for `SMTP_TIMEOUT`, `SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE` and any `SMTP_*` on a `504`; `False` otherwise |
| Non-2xx without the envelope | `INVALID_RESPONSE`, keeping the status | `False` |
| Any 3xx | `INVALID_RESPONSE`, keeping the status | `False` |
| 2xx whose body is not a JSON object (invalid UTF-8 is decoded with replacement first) | `INVALID_RESPONSE` | `True` |
| Body over the cap (#283): on a 2xx / on any other status | `INVALID_RESPONSE` | `True` / `False` |

Deviation: Node's per-attempt timeout is always ambiguous; here a timeout during `connect()` is not, since nothing was written.

### Retry policy and Idempotency-Key (`errors-and-retry.md > Retry policy and Idempotency-Key`)

Parity with Node's [Retry policy](../clients/nodejs.md#retry-policy):

- On by default, `max_retries=2` (at most 3 attempts), opt-out with `0`. Every attempt of one `send` sends the same body and the same `Idempotency-Key`; the next `send` gets a new key.
- Backoff before retry *n*: `min(retry_delay * 2**(n-1), 8.0)` seconds with `time.sleep`, no jitter, no `Retry-After` (`/v1` sends none).
- Decision from `code`, `status_code` and `possibly_sent`, in Node's order: (1) never retried: `INVALID_RESPONSE`, `CLIENT_CONFIGURATION`, `SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE`, `IDEMPOTENCY_KEY_REUSED`; (2) an ambiguous attempt only with `retry_ambiguous=True`; (3) `NETWORK_ERROR`, `SMTP_CONNECTION_FAILED`, `SMTP_TEMPORARY_FAILURE` retried; (4) `SMTP_TIMEOUT` retried (gated by 2); (5) an unknown `SMTP_*` retried on `503` or `504` (the `504` gated by 2), not on `502`; (6) anything else not retried.
- Outcome: the **last** error is raised, with `possibly_sent=True` if **any** attempt was ambiguous.
- Thanks to the phase rule, the default client (no `retry_ambiguous`) retries every connect failure, which Node retries only for the cause codes it recognises.
- **Rejected:** jitter (one sender per process, low volume; a thundering herd needs many clients failing at the same instant; can be added later without a breaking change); retries off by default (parity, and the default never risks a duplicate).

### Deviations from the Node client

| Node | Python | Why |
| --- | --- | --- |
| `camelCase`, milliseconds (`timeoutMs`, `retryDelayMs`) | `snake_case`, seconds (`timeout`, `retry_delay`) | Python naming; the standard library's timeouts are in seconds. |
| Options object | Keyword-only arguments | Python idiom; swapping `token` and `base_url` is impossible. |
| `send(message, { signal, idempotencyKey })` | `send(*, to, subject, text, html, idempotency_key)` | Typed whitelist; there is no `AbortSignal`. |
| `ABORTED` code, `signal` | None; `KeyboardInterrupt` and friends propagate | Sync API, no cancellation primitive. |
| `VERSION` | `__version__` | Python convention. |
| Absent fields on the error | `None` | Python attributes are always defined. |
| Transport ambiguity from cause codes; timeout always ambiguous | Phase rule; a connect timeout is not ambiguous | `http.client` exposes the phases. |
| `User-Agent: node` (undici default) | `User-Agent: pidgey-client-python/<version>` | Identify the client in server logs. |
| — | `close()` and context manager | Python resource idiom for kept connections. |
| No whole-call option (`AbortSignal.timeout()` instead) | `total_timeout` option, default `None` | No `AbortSignal` in sync Python. |
| JSON body as produced by `JSON.stringify` (UTF-8) | `ensure_ascii=False`, UTF-8 | Same wire size as Node. |
| Pack check, `.d.ts` declarations | Generated `TypedDict` module | Python typing. |

### Scope boundaries

- **In:** the eight #276 markers above and the constraints `packaging.md` hands to #276 (timeouts, redirects, the phase-based classification, TLS verification and `ssl_context`, stale keep-alive, several addresses).
- **Out, handed on:** the response body cap, the token redaction and `repr` safety, connection sharing across threads and across `fork()` (a client created before gunicorn's `--preload` fork must not share a kept socket between workers) → #283; the test framework and coverage → #279; the generator and `jsonschema` join the Poetry group, and ruff/mypy formatting of the generated module → #280.
- **Forward compatibility** is already decided in `errors-and-retry.md`; this issue only adds that the success body passes through unchanged.

### Backward compatibility

No Python package has been released, so nothing breaks. For later releases (rules owned by #282): adding an option, a client-local code or a header is not breaking; changing a default (`timeout`, `total_timeout`, `max_retries`, `retry_ambiguous`), removing an option or narrowing what `send` accepts is.

### Testing strategy (handed to #279)

Required cases beyond those in `packaging.md`: each row of the classification table; the retry decision order, including an unknown `SMTP_*` on `502`/`503`/`504`; `total_timeout` stopping before a backoff or an attempt that cannot fit, and cutting an attempt's deadline; the backoff cap (tested with a tiny `retry_delay` and a spy on the sleep, as Node); the cleartext exempt/non-exempt host set; userinfo and query refusals; option type checks (`True` refused as an `int`); the stale-connection probe (the server closes an idle keep-alive connection, then the next `send` succeeds on a fresh one); `PidgeyError` pickle round trip; a non-ASCII body sent as UTF-8; `__version__` equal to `pyproject.toml`; the generated types up to date; the contract test.

### Performance and security

TLS verification is always on and cannot be turned off by an option. The `User-Agent` discloses only the client version. Everything else (token hiding, body caps, connection reuse, thread safety) is #283's.

## Benefits

- The Python client gets a complete, reviewable public contract before any code is written, so the implementation sub-issues (#285) start from decisions rather than questions.
- Consumers of both clients get the same error codes, classification and retry semantics; every place the Python client differs is listed with its reason.
