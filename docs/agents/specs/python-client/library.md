# Python Client: Library (spec)

Part of the [Python client spec](../python-client.md). The library is the client of one
operation, `POST /v1/messages`, as documented in
[api/endpoints/sending.md](../../api/endpoints/sending.md). Its errors and retries are in
[errors-and-retry.md](errors-and-retry.md); the optional Django backend built on it is in
[django.md](django.md).

The model is the Node.js library `pidgey-client`, described as built in
[clients/nodejs.md](../../clients/nodejs.md). Parity with it is the default; every deviation is
listed with its reason in [Deviations from the Node client](#deviations-from-the-node-client).
Names are `snake_case`, and durations are in **seconds** (`float`), as Python's `socket` and
`http.client` use.

## Decided

- **One operation.** The library calls `POST /v1/messages` and nothing else: no admin API (its
  routes are cookie-session only), no other `/v1` route.
- **Authentication.** Every request carries `Authorization: Bearer <token>`, with a token of
  scope `send` ([api/authentication/api-tokens.md](../../api/authentication/api-tokens.md)).
- **The v1 field whitelist.** The request body holds only the v1 fields of
  [email/message-scope.md](../../email/message-scope.md#v1):

  | Field | Rule (enforced by the API) |
  | --- | --- |
  | `to` | Required. A **single** recipient address (ASCII only). |
  | `subject` | Required. At most **255 characters**, no control characters. |
  | `text` | Plain-text body. At least one of `text` and `html`; an empty string counts as not sent. |
  | `html` | HTML body. When both are given, the server builds a `multipart/alternative` message. |

  Any other field is not sent: several recipients, `cc`/`bcc`, `reply_to`, custom headers, a
  `from` override, attachments and templates are future API fields
  ([email/message-scope.md](../../email/message-scope.md#pending-decisions-future-scope)), and
  supporting one is a client release. The `From:` header is set by the server, from the active
  SMTP connection's `fromAddress`.
- **Size limits** are the API's: a 1 MiB request body (`413 HTTP_413`) and the 255-character
  `subject` (`400 VALIDATION_FAILED`)
  ([api/endpoints/sending.md](../../api/endpoints/sending.md#size-limits)).
- **Synchronous API.** The first version is synchronous: Django's `send_mail` and gunicorn sync
  workers are synchronous. An async API is a non-goal, but the HTTP layer chosen in
  [packaging.md](packaging.md#dependencies) must not block adding one later. That layer is the
  standard library's `http.client` ([packaging.md](packaging.md#http-layer)).
- **Usable without Django.** The library is a plain Python package: importing and using it needs
  no Django install and no Django settings. Django support is the optional extra of
  [django.md](django.md).
- **No backend change.** The library consumes the API as built, including the optional
  `Idempotency-Key` request header and the `Idempotent-Replayed` response header
  ([api/endpoints/sending.md](../../api/endpoints/sending.md#idempotency-key)).

## Surface

```python
import os

from pidgey_client import PidgeyClient, PidgeyError

with PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"],  # e.g. pdg_example...
    base_url="https://pidgey.example.com",
) as client:
    try:
        result = client.send(
            to="user@example.com",
            subject="Hello",
            text="Hi!",
            html="<p>Hi!</p>",
        )
        # result: {"status": "sent", "smtp": {"code": 250, "message": "OK: queued as 1a2b3c"},
        #          "replayed": False}
    except PidgeyError as error:
        error.status_code    # e.g. 409
        error.code           # e.g. "NO_SMTP_CONNECTION"
        error.message        # from the envelope
        error.details        # validation details, or None
        error.smtp           # {"code": ..., "message": ...} when the SMTP server replied, or None
        error.possibly_sent  # True when the message may have been delivered

    # An optional caller key (same format as the server's), see "Request headers" below.
    client.send(to="user@example.com", subject="Hello", text="Hi!", idempotency_key="order-1234")
```

The Node client is built with required `token` and `baseUrl`, optional `allowInsecureHttp`,
`maxRetries`, `retryDelayMs`, `retryAmbiguous` and `timeoutMs`; its `send` returns the success
body unchanged plus `replayed` ([clients/nodejs.md](../../clients/nodejs.md#options)).

**Decision:**

- **Exports:** `PidgeyClient`, `PidgeyError` and `__version__` (a string literal kept equal to
  `pyproject.toml` by a test, the counterpart of Node's `VERSION`), and nothing else public.
- **Constructor**, every argument keyword-only (so `token` and `base_url` cannot be swapped):
  `PidgeyClient(*, token, base_url, allow_insecure_http=False, max_retries=2, retry_delay=0.5, retry_ambiguous=False, timeout=30.0, total_timeout=None)`.
  It validates at once and raises `PidgeyError` `CLIENT_CONFIGURATION` before any request; the
  message never includes the token or the URL
  ([errors-and-retry.md](errors-and-retry.md#error-class-and-codes)).

  | Option | Default | Valid |
  | --- | --- | --- |
  | `token` | required | A `str`; surrounding whitespace is stripped; the rest is non-empty visible ASCII (`[\x21-\x7E]+`). Why: `http.client` encodes header values as Latin-1 and rejects CR/LF, so a bad token would otherwise fail mid-request. |
  | `base_url` | required | `http` or `https` scheme, a host, no userinfo (`user:pass@`), no query or fragment, a valid port. The endpoint is `<base_url>/v1/messages`; a trailing slash is dropped and a path prefix kept. Userinfo is refused (Node's `fetch` refuses it too) and never echoed. |
  | `allow_insecure_http` | `False` | A `bool` (exactly; `1` is refused). See [Cleartext rule](#cleartext-rule). |
  | `max_retries` | `2` | A non-negative `int`, not a `bool`. |
  | `retry_delay` | `0.5` | A finite, non-negative `int` or `float` (seconds), not a `bool`. |
  | `retry_ambiguous` | `False` | A `bool`. |
  | `timeout` | `30.0` | A finite, positive `int` or `float` (seconds), not a `bool`. See [Timeouts and redirects](#timeouts-and-redirects). |
  | `total_timeout` | `None` | `None` (unbounded) or a finite, positive `int` or `float` (seconds), not a `bool`. See [Timeouts and redirects](#timeouts-and-redirects). |

  What the retry options do is in
  [errors-and-retry.md](errors-and-retry.md#retry-policy-and-idempotency-key).
- **`send(*, to, subject, text=None, html=None, idempotency_key=None)`**: keyword arguments, not
  a dict. Why: the v1 whitelist becomes the signature (an unknown field is a `TypeError` from
  Python itself, IDEs and type checkers see the fields), and supporting a new API field is a
  client release anyway.
  - `None` means "not sent".
  - Each message field must be a `str` or `None`, otherwise `CLIENT_CONFIGURATION`. This is a
    type check, not one of the API's value rules: the API stays the only validator, as in Node;
    lengths, address syntax, "at least one of `text`/`html`" and empty strings are left to it.
  - A missing or unknown keyword argument is Python's own `TypeError`: a call-site bug, not a
    send failure.
- **Result:** a `dict`, the success body unchanged plus `replayed` (`True` only with
  `Idempotent-Replayed: true`), typed as the `SendResult` `TypedDict`
  ([OpenAPI document](#openapi-document)). Why: a field the API adds reaches the consumer without
  a client release, as in Node.
- **Connections:** `close()` closes any kept connection, and the client is a context manager
  (`with PidgeyClient(...) as client:`); after `close()` the client stays usable and the next
  `send` reconnects. How connections are kept and shared across threads is #283's
  ([Performance and security](#performance-and-security)).
- **TLS:** `ssl.create_default_context()`, verification always on. No `ssl_context` option and no
  verify-off switch in v1: a private CA is covered by OpenSSL's `SSL_CERT_FILE` /
  `SSL_CERT_DIR`, which the default context honours (the README says so). An `ssl_context` option
  can be added later without a breaking change.

**Rejected:**

- A `send(message: dict)` signature: untyped, and the dict whitelist is what keyword arguments
  already give.
- A frozen dataclass result: it drops fields the API adds, or needs a `raw` escape hatch.
- Positional constructor arguments.
- `ValueError` / `TypeError` for bad option values: the classification would stop being total,
  since one `except PidgeyError` would no longer cover configuration.
- A `verify=False` option: a footgun with no consumer.

## Request headers

The Node client sends `Content-Type` and `Accept` as `application/json`, no `Origin`, and an
`Idempotency-Key` on every call: the caller's key or a UUID generated once per `send`
([clients/nodejs.md](../../clients/nodejs.md#sendmessage--signal-idempotencykey-)). Whether it
retries with that key is in [errors-and-retry.md](errors-and-retry.md#retry-policy-and-idempotency-key).

**Decision:**

- `Authorization: Bearer <token>`, `Content-Type: application/json`, `Accept: application/json`,
  no `Origin`. `Host`, `Content-Length` and `Accept-Encoding: identity` are added by
  `http.client` (no compressed responses to decode).
- `Idempotency-Key` on **every** call: the caller's `idempotency_key` (`[\x21-\x7E]{1,255}`, else
  `CLIENT_CONFIGURATION`, never echoed) or `str(uuid.uuid4())`, generated once per `send` and
  reused by every attempt of that call.
- `User-Agent: pidgey-client-python/<__version__>`, not configurable. This deviates from Node,
  which sends undici's default (`node`). Why: it lets Pidgey's logs tell the clients apart; it
  reveals only the client version.
- **Body:** `json.dumps(..., ensure_ascii=False)` encoded as UTF-8. Why: with the default
  `ensure_ascii=True` a non-ASCII character becomes a 6-byte `\uXXXX` escape (2 × 6 bytes outside
  the BMP), so a Portuguese or CJK body would hit the 1 MiB `413` much earlier than the same
  message from Node. A `str` with lone surrogates cannot be encoded: `CLIENT_CONFIGURATION`, no
  request.

## Timeouts and redirects

The Node client bounds each attempt with `timeoutMs` (default 30 s) and never follows a
redirect: any 3xx is an error, so the `POST` is not replayed as a `GET` and the token goes to no
other host ([clients/nodejs.md](../../clients/nodejs.md#sendmessage--signal-idempotencykey-)).

The chosen HTTP layer, `http.client`, never follows redirects and supports a per-attempt deadline
through per-phase socket timeouts ([packaging.md](packaging.md#http-layer)).

**Decision:**

- **One per-attempt deadline**, `timeout` (default 30 s, parity), covering connect, write,
  response headers and body read: the socket timeout is reset to the time remaining before each
  phase. A separate connect timeout is not added (parity; it can be added later without a
  breaking change).
- **Several addresses:** `socket.create_connection` tries each resolved address in turn with the
  remaining time, so a black-holed first address (typically IPv6) can use up the whole attempt.
  Accepted and stated in the README; such a failure is a connect failure, so it is not sent and
  is retried.
- **Whole-call bound:** an optional `total_timeout` (seconds, default `None`, so the defaults
  stay Node's).
  - When set, it bounds the whole `send`: each attempt's deadline is
    `min(timeout, time remaining)`, and no backoff wait or new attempt starts if the time
    remaining cannot cover the wait (the last error is then raised, as when the retries run out).
  - An attempt cut short by `total_timeout` is classified like a per-attempt timeout, by the
    phase rule ([errors-and-retry.md](errors-and-retry.md#failure-classification)).
  - Worst case with the defaults and no `total_timeout`: about 91.5 s (3 × 30 s plus 0.5 s and
    1 s of backoff), stated in the README with an example that fits under gunicorn's default 30 s
    worker timeout (`timeout=10, total_timeout=25`).
  - This deviates from Node, which has no such option and rejected a `deadlineMs` because it
    duplicated `AbortSignal.timeout()`. Why: sync Python has no `AbortSignal`, so the option is
    the only way to bound a call.
  - The Django backend exposes it as `PIDGEY_TOTAL_TIMEOUT` ([django.md](django.md#backend)).
- **Redirects:** `http.client` never follows one. Any 3xx is `INVALID_RESPONSE`, keeping
  `status_code`, with `possibly_sent=False` (parity), so the `POST` is never replayed and the
  token goes to no other host.
- **Stale keep-alive connection:** before reusing a kept connection, the client checks without
  blocking whether its socket is readable (`select` with a zero timeout; readable on an idle
  connection means the server closed it or sent garbage). If it is, the connection is discarded
  and a fresh one is opened, so the common idle close never becomes an ambiguous error. The
  remaining race (a close that arrives after the check) is classified by the phase rule, which
  makes it ambiguous. This is the approach of `urllib3`'s `is_connection_dropped`.

**Rejected:**

- A default total bound: a deviation from Node's defaults that would turn slow but legitimate
  SMTP sends into ambiguous errors.
- A per-call `send(timeout=...)` override: the bound is a deployment property, set once with the
  client; it can be added later without a breaking change.
- Strict parity with no bound: no way to fit a call under a web worker's timeout without giving up
  retries.

## Cleartext rule

The Node client refuses an `http:` URL on a non-loopback host unless the caller opts in, because
the Bearer token would travel in clear text
([clients/nodejs.md](../../clients/nodejs.md#options)).

**Decision:** parity. An `http` URL on a non-loopback host needs `allow_insecure_http=True`,
otherwise `CLIENT_CONFIGURATION` (naming the reason, not the token or the URL). The check runs on
`urllib.parse.urlsplit(base_url).hostname` (lower-cased, brackets removed), with no DNS lookup:

- exempt: `localhost`; any address `ipaddress.ip_address` parses as IPv4 in `127.0.0.0/8`; `::1`;
- not exempt: `localhost.`, `*.localhost`, `::ffff:127.0.0.1`, `0.0.0.0`, and short forms such as
  `127.1` that `ipaddress` does not parse (this errs on the safe side; Node's URL parser
  normalises `127.1`, Python's does not).

With `https` the option has no effect. No warning is printed and there is no environment opt-in
(parity).

**Rejected:** as in Node: staying silent, a warning only, and requiring the opt-in on loopback
([clients/nodejs.md](../../clients/nodejs.md#options)).

## OpenAPI document

The `/v1` contract is published as the OpenAPI 3.1 document served at `GET /v1/openapi.json`,
the committed file `source/openapi/v1.json`
([api/endpoints/openapi.md](../../api/endpoints/openapi.md)). `/v1` is additive-only, so the
client keeps working as the API grows. The Node client generates its types from the committed
file, never fetches the document at runtime, and checks its fixtures against it in a contract
spec ([clients/nodejs.md](../../clients/nodejs.md#types)). The contract test of the Python
client is in [testing.md](testing.md#tests).

**Decision:**

- **Generated types**, parity: `src/pidgey_client/_types_v1.py` is generated from
  `source/openapi/v1.json` as `typing.TypedDict` classes (`SendMessageRequest`,
  `SendMessageResponse`, `SmtpReply`, the error envelope) by `datamodel-code-generator`
  (`--output-model-type typing.TypedDict --formatters ruff-check ruff-format --disable-timestamp`,
  OpenAPI 3.1 input), and **committed**.
  - `--formatters ruff-check ruff-format` formats the module with the project's ruff
    configuration, and `--disable-timestamp` keeps the up-to-date check byte-stable
    ([development.md > Lint and types](development.md#lint-and-types)).
  - The generator is pinned to an exact version in the Poetry development group: the up-to-date
    check compares the output byte for byte.
  - The module is never edited by hand; a `/v1` document change regenerates it in the same change
    set.
  - The generated module has only standard-library imports, so the zero-runtime-dependency rule
    holds ([packaging.md](packaging.md#http-layer)).
- The public `SendResult` is `SendMessageResponse` plus `replayed: bool`; `PidgeyError.smtp` is
  typed `SmtpReply`.
- **Never read at runtime**, as Node.
- **Contract test** (a pytest suite, [testing.md](testing.md#framework-and-tools)): the request bodies
  `send` puts on the wire and every shared response fixture validate against the document with
  `jsonschema` (draft 2020-12, a pinned development dependency); regenerating the types in memory
  equals the committed module.

**Rejected:**

- Hand-written types: they drift from the document.
- Generating the whole client: `openapi-python-client` and similar bring runtime dependencies,
  typically `httpx` and `attrs`, and a generic shape, while the retry and classification are
  hand-designed.
- pydantic models: a runtime dependency.
- No types at all: the package ships `py.typed` (decided by #280,
  [development.md](development.md#lint-and-types)), and untyped results would make it useless.

## Performance and security

The Node client keeps the token out of `console.log(client)` and of every error message,
redacts it from response bodies, reads at most 64 KiB of a response, reuses connections through
the default keep-alive, and keeps no per-call state, so concurrent sends on one client are
independent ([clients/nodejs.md](../../clients/nodejs.md#modules),
[`PidgeyError`](../../clients/nodejs.md#pidgeyerror)).

With the chosen HTTP layer, an `HTTPSConnection` kept for reuse is not thread-safe
([packaging.md](packaging.md#http-layer)).

Constraints handed on by the decisions above: a client created before a `fork()` (gunicorn
`--preload`) must not share a kept socket between processes; the response body cap is the one the
[failure classification](errors-and-retry.md#failure-classification) refers to; `repr()` of a
`PidgeyError` never shows `body` ([errors-and-retry.md](errors-and-retry.md#error-class-and-codes)).

**Pending decision** (#283): how does the client keep the token out of logs, `repr()` and exception messages, reuse connections, cap response bodies, and behave when one client is shared across threads?

## Deviations from the Node client

Everything not listed here follows [clients/nodejs.md](../../clients/nodejs.md). The errors and
the retry policy behind some rows are in [errors-and-retry.md](errors-and-retry.md).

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
| (none) | `close()` and context manager | Python resource idiom for kept connections. |
| No whole-call option (`AbortSignal.timeout()` instead) | `total_timeout` option, default `None` | No `AbortSignal` in sync Python. |
| JSON body as produced by `JSON.stringify` (UTF-8) | `ensure_ascii=False`, UTF-8 | Same wire size as Node. |
| Pack check, `.d.ts` declarations | Generated `TypedDict` module | Python typing. |
