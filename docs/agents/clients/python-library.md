# Python client: library behaviour

The behaviour of `PidgeyClient` in [`pidgey-client`](python.md). It is the client of one
operation, `POST /v1/messages` ([api/endpoints/sending.md](../api/endpoints/sending.md)), with a
token of scope `send`. Where it differs from the Node.js library is listed in
[Deviations](python.md#deviations-from-the-node-client). It is usable without Django.

## Surface

```python
from pidgey_client import PidgeyClient, PidgeyError

with PidgeyClient(token=token, base_url="https://pidgey.example.com") as client:
    try:
        result = client.send(to="user@example.com", subject="Hello", text="Hi!")
        # {"status": "sent", "smtp": {"code": 250, "message": "..."}, "replayed": False}
    except PidgeyError as error:
        error.code, error.possibly_sent
```

The only public names are `PidgeyClient`, `PidgeyError` and `__version__`.

### Constructor

Every argument is keyword-only. It validates at once and raises `PidgeyError`
`CLIENT_CONFIGURATION`, whose message never includes the token or the URL.

| Option | Default | Valid |
| --- | --- | --- |
| `token` | required | A `str`; surrounding whitespace is stripped; the rest is at least 16 visible ASCII characters. |
| `base_url` | required | Visible ASCII, `http` or `https`, a host, no userinfo, query or fragment, a valid port. The endpoint is `<base_url>/v1/messages`; a trailing slash is dropped and a path prefix kept. |
| `allow_insecure_http` | `False` | A `bool` (exactly; `1` is refused). |
| `max_retries` | `2` | A non-negative `int`, not a `bool`. |
| `retry_delay` | `0.5` | A finite, non-negative number of seconds, not a `bool`. |
| `retry_ambiguous` | `False` | A `bool`. |
| `timeout` | `30.0` | A finite, positive number of seconds, not a `bool`. |
| `total_timeout` | `None` | `None` (unbounded) or a finite, positive number of seconds. |

The token is never read from the environment by the library.

### `send`

`send(*, to, subject, text=None, html=None, integration=None, idempotency_key=None)`. Keyword
arguments make the v1 field whitelist the signature
([email/message-scope.md](../email/message-scope.md#v1)); a missing or unknown one is Python's own
`TypeError`.

- `None` means "not sent". Each message field must be a `str` or `None`; only the type is
  checked, and the API is the only validator of values (size limits included).
- The result is a `dict`, the success body unchanged plus `replayed` (`True` only with
  `Idempotent-Replayed: true`), typed as `SendResult`. A field the API adds reaches the caller
  without a client release.

### Request headers

- `Authorization: Bearer <token>`, `Content-Type` and `Accept` `application/json`,
  `Accept-Encoding: identity`, `Content-Length`, no `Origin`.
- `Idempotency-Key` on **every** call: the caller's `idempotency_key` (1 to 255 visible ASCII
  characters, never echoed) or a UUID generated once per `send` and reused by every attempt.
- The body is UTF-8 with `ensure_ascii=False`, so non-ASCII text does not inflate towards the
  1 MiB limit. A string that cannot be encoded (a lone surrogate) is `CLIENT_CONFIGURATION`.

### Integration selector

`send` takes an optional keyword argument, `integration`, sent as the request body field of the
same name ([request selector](../api/endpoints/sending.md#request-selector)).

- `None`, the default, omits the field: the request is byte-identical to one without the
  argument.
- A value that is not a `str` raises `PidgeyError` `CLIENT_CONFIGURATION`, and nothing is sent.
- A `str` is never trimmed, lowercased or dropped: `""` is sent, and the API refuses it
  (`400 VALIDATION_FAILED`).
- There is no constructor default and no environment variable.
- `422 UNKNOWN_INTEGRATION` raises `PidgeyError` with that `code` and `possibly_sent=False`, and
  is never retried, whatever the options. Retries of other failures repeat the same body,
  selector included.
- Reusing an `idempotency_key` with another selector, or adding or removing it, answers
  `422 IDEMPOTENCY_KEY_REUSED`.
- **Minimum server version: Pidgey 0.7.0.** An older server (or one rolled back below it)
  silently ignores the field and sends through the token's lowest-id usable integration. The
  client does not detect or refuse older servers.

The [Django backend](python-django.md#integration-selector-of-the-backend) takes the same selector.

### Client identification

Every request carries `User-Agent: pidgey-client-python/<version>`. The server reads it and logs
the library as `python` with that version in its
[send-request line](../api/endpoints/sending.md#send-request-log-line), for diagnostics only.

> Folded from spec `docs/agents/specs/client-version-logging.md` by #404.

## Timeouts and redirects

- **`timeout`** bounds each attempt as a whole (connect, write, headers and body): the socket
  timeout is reset to the time remaining before each phase and before every `recv`, so a server
  dripping its answer cannot stretch an attempt. There is no separate connect timeout.
- **Several addresses** are tried in turn with the time remaining, so a black-holed first address
  (typically IPv6) can use up the attempt. That is a connect failure: not sent, and retried.
- **`total_timeout`** bounds the whole `send`, waits included ([Retries](#retries)). With the
  defaults and no `total_timeout`, the worst case is about 91.5 s; under gunicorn's default 30 s
  worker timeout, use for example `timeout=10, total_timeout=25`. A default total bound was
  rejected: it would turn slow but legitimate SMTP sends into ambiguous errors.
- The name resolution is not bounded by `timeout` or `total_timeout`.
- **Redirects** are never followed: any 3xx is `INVALID_RESPONSE`, so the `POST` is never
  replayed and the token goes to no other host.
- **Stale keep-alive connections** are detected before reuse (a readable idle socket is
  discarded), so an idle close by the server does not become an ambiguous error. The remaining
  race is classified as ambiguous.

## Cleartext rule and TLS

An `http` URL on a non-loopback host needs `allow_insecure_http=True`, as in Node, because the
token would travel in clear text. No DNS lookup is made: `localhost`, `127.0.0.0/8` and `::1` are
exempt; `localhost.`, `*.localhost`, `::ffff:127.0.0.1`, `0.0.0.0` and short forms such as
`127.1` are not. No warning and no environment opt-in.

TLS uses `ssl.create_default_context()`: verification is always on, with no switch and no
`ssl_context` option (it can be added later). A private CA is covered by `SSL_CERT_FILE` /
`SSL_CERT_DIR`. The system trust store is used. **Proxies are not supported:** `HTTP(S)_PROXY` is
ignored, so the token never goes to a proxy the environment injects.

## Types

`_types_v1.py` is generated from `source/openapi/v1.json`
([api/endpoints/openapi.md](../api/endpoints/openapi.md)) as `TypedDict` classes by
`datamodel-code-generator`, committed, never edited by hand and never read from the server at
runtime. A `/v1` document change regenerates it in the same change set
([command](python.md#commands)). The contract test validates the request bodies and response
fixtures against the document and fails when the module is stale. Rejected: hand-written types
(drift), a generated client and pydantic models (runtime dependencies).

## Errors

One class, `PidgeyError(Exception)`, for every failure of `send` and every configuration mistake,
so one `except` covers everything and callers branch on `code`, a plain `str` (an unknown API
code passes through as received). An exception hierarchy was rejected.

| Attribute | Notes |
| --- | --- |
| `code` | The API's code ([endpoint errors](../api/endpoints/sending.md#errors)) or `CLIENT_CONFIGURATION`, `NETWORK_ERROR`, `INVALID_RESPONSE`. |
| `message` | |
| `possibly_sent` | Whether the message may have been delivered. |
| `status_code` | The envelope's, else the HTTP status, else `None`. |
| `details` | The envelope's validation details, or `None`. |
| `smtp` | The envelope's SMTP reply, or `None`. |
| `body` | The redacted response text cut to 4 KiB without splitting a character, when one was read. |
| `body_truncated` | Whether `body` was cut. |

`str(error)` is `message`; `repr(error)` shows `code` and `message` only. `PidgeyError` survives
`pickle` (for Celery and multiprocessing). A `NETWORK_ERROR` or `INVALID_RESPONSE` built from a
Python exception is raised `from` it. `KeyboardInterrupt`, `SystemExit` and other
non-`Exception`s propagate unwrapped, and delivery is then unknown.

## Failure classification

`possibly_sent` follows Node's table ([nodejs.md](nodejs.md#failure-classification)), with the
transport rule replaced by the phases of `http.client`:

| Outcome | Code | `possibly_sent` |
| --- | --- | --- |
| Failure while connecting (DNS, refused, unreachable, connect timeout, TLS handshake or certificate) | `NETWORK_ERROR` | `False` |
| Failure from the first write on (write error, reset, early close, bad status line, timeout) | `NETWORK_ERROR` | `True` |
| Response header limits exceeded (line too long, too many headers) | `INVALID_RESPONSE`, no `status_code` | `True` |
| Error envelope on a non-2xx | The envelope's | `True` for `SMTP_TIMEOUT`, `SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE`, any `SMTP_*` on a `504` and any code on a `500`; else `False` |
| Non-2xx without the envelope, `5xx` | `INVALID_RESPONSE` | `True` |
| Non-2xx without the envelope, other statuses, and any 3xx | `INVALID_RESPONSE` | `False` |
| 2xx whose body is not a JSON object | `INVALID_RESPONSE` | `True` |
| Body over the cap, on a 2xx or `5xx` | `INVALID_RESPONSE` | `True` |
| Body over the cap, other statuses | `INVALID_RESPONSE` | `False` |

## Retries

`send` makes at most `max_retries + 1` attempts (3 by default), all with the same body bytes and
`Idempotency-Key`. Which failures are retried follows the
[decision order](#decision-order) below: by default only transient failures that delivered
nothing, and with `retry_ambiguous` also the transient ones that may have delivered. The wait before retry *n* (1-based) is
`min(retry_delay * 2**(n-1), 8.0)` seconds, through `time.sleep`, with no jitter. No state of the
loop is kept on the client, so sharing it across threads is unaffected.

### Decision order

From `code`, `status_code` and `possibly_sent`, in this order, the same as Node's
([nodejs.md](nodejs.md#retry-policy)):

1. Never retried: `INVALID_RESPONSE`, `CLIENT_CONFIGURATION`, `SMTP_PROTOCOL_ERROR`,
   `IDEMPOTENCY_KEY_IN_USE`, `IDEMPOTENCY_KEY_REUSED`, `UNKNOWN_INTEGRATION`.
2. An ambiguous attempt (`possibly_sent`) is retried only with `retry_ambiguous=True`.
3. `NETWORK_ERROR`, `SMTP_CONNECTION_FAILED` and `SMTP_TEMPORARY_FAILURE` are retried.
4. `SMTP_TIMEOUT` is retried (gated by step 2).
5. An unknown `SMTP_*` code is retried on a `503` or a `504` (the `504` gated by step 2), not on a
   `502`.
6. Anything else is not retried.

The rule reads the code, not the status, because `502` mixes transient and permanent failures
([email/failures.md](../email/failures.md#codes)). There is no `Retry-After`. Jitter was rejected
(one sender per process); it can be added later.

### Deadlines and outcome

- Each attempt has its own `timeout` deadline, cut to the `total_timeout` deadline of the call when
  that is sooner. The first attempt is always made.
- No wait starts when the time left of `total_timeout` is less than **or equal to** the delay: the
  attempt after it would have no time.
- No retry starts when no time is left after the wait (an oversleep, or a `retry_delay` of `0`).

Outcome:

- The error raised is always the **last** attempt's, whether it is not retryable, the retries ran
  out or `total_timeout` stopped the loop.
- Its `possibly_sent` is `True` if **any** attempt may have delivered the message.
- Its `__cause__` is that of the last attempt. Earlier errors and causes are dropped, not chained.

One difference from the letter of Node's `retry.js`, with no difference in behaviour:

- The backoff bounds `retry_delay` to 8 s and the exponent to 64 **before** the product, so no
  accepted option (a huge `max_retries` or `retry_delay`) raises `OverflowError`; Node gets
  `Infinity` and caps it.

## Token secrecy

- The token is held only in a private `_Secret` wrapper, which shows `[redacted]` and cannot be
  pickled or copied. It is wrapped on the constructor's first line, and the header value is built
  inline, so no frame of the library holds the raw token under a name.
- `repr(client)` shows `base_url` only, and a client cannot be pickled or copied.
- The exceptions kept as causes have the frames of their whole `__cause__` / `__context__` chain
  cleared, because `http.client`'s frames hold the `Authorization` header that error reporters
  would capture. The token is also redacted from their messages, since a server's answer can be
  quoted there.
- The token is replaced with `[redacted]` in the response text before it is parsed or cut, in its
  raw, JSON-escaped (also with `\/`) and URL-encoded forms. Other encodings are not covered.
- The library logs nothing and keeps `http.client`'s debug output off.

## Connections and thread safety

- One client may be shared across threads; it keeps no per-call state.
- Idle connections are kept in a lock-protected pool (at most 10, not configurable), and the lock
  is never held across I/O, so concurrent sends run in parallel. A connection is dropped after an
  error, an unread or over-cap body or `Connection: close`.
- **Fork safety:** the pool checks the PID before taking its lock and, in a new process, starts
  fresh without closing the parent's sockets (gunicorn `--preload`, multiprocessing, Celery
  prefork).
- `close()` (or leaving the `with` block) closes the kept connections; the client stays usable.

## Response body cap

At most **64 KiB** of a response body is read, as in Node: more is `INVALID_RESPONSE` and the
connection is dropped. A compressed answer is never decompressed. Invalid UTF-8 is decoded with
replacement, and a leading byte order mark is ignored.
