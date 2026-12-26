# Python Client: Errors and Retry (spec)

Part of the [Python client spec](../python-client.md). How the library of
[library.md](library.md) reports a failed `send`, and whether it retries.

The model is the Node.js library, described as built in
[clients/nodejs.md](../../clients/nodejs.md) (its
[Retry policy](../../clients/nodejs.md#retry-policy),
[`PidgeyError`](../../clients/nodejs.md#pidgeyerror) and
[Failure classification](../../clients/nodejs.md#failure-classification)). Parity with it is the
default; every deviation is listed in
[library.md](library.md#deviations-from-the-node-client).

## Decided

- **The error envelope and its codes are the API's.** Every error answer of
  `POST /v1/messages` carries the envelope of
  [api/conventions/errors.md](../../api/conventions/errors.md#envelope): `error.code`,
  `error.message`, `error.details` (validation errors only), `error.smtp` (SMTP failures, when
  the server replied), `statusCode` and `timestamp`. The client surfaces these as received; it
  invents no API code.
- **The codes of the endpoint** are those of its errors table
  ([api/endpoints/sending.md](../../api/endpoints/sending.md#errors)): `401 UNAUTHORIZED`,
  `403 FORBIDDEN`, `400 BAD_REQUEST`, `400 VALIDATION_FAILED`, `413 HTTP_413`, `415 HTTP_415`,
  `422 IDEMPOTENCY_KEY_REUSED`, `422 UNKNOWN_INTEGRATION`, `409 IDEMPOTENCY_KEY_IN_USE`, the
  `409` connection codes
  (`NO_SMTP_CONNECTION`, `SMTP_INSECURE_CREDENTIALS`, `SMTP_HOST_NOT_ALLOWED`,
  `SMTP_PASSWORD_UNREADABLE`), the `502` / `503` / `504` `SMTP_*` codes and
  `500 INTERNAL_ERROR`. What each `SMTP_*` code means, and that its `error.message` is a fixed
  string, is in [email/failures.md](../../email/failures.md).
- **Retry by code, not by status.** `502` mixes a transient failure (`SMTP_CONNECTION_FAILED`)
  with permanent ones (`SMTP_REJECTED`, `SMTP_AUTH_FAILED`, `SMTP_TLS_FAILED`)
  ([email/failures.md](../../email/failures.md#codes)), so whatever the policy, it reads
  `error.code`.
- **Some failures leave delivery unknown.** An `SMTP_TIMEOUT` after the final `.` does not prove
  non-delivery ([email/failures.md](../../email/failures.md#classification-rules)), and SMTP has
  no idempotency: a stored `504 SMTP_TIMEOUT` or `502 SMTP_PROTOCOL_ERROR` is replayed by the
  server, never re-sent ([api/endpoints/sending.md](../../api/endpoints/sending.md#idempotency-key)).
- **Forward compatibility.** `/v1` may add error codes
  ([api/endpoints/openapi.md](../../api/endpoints/openapi.md#v1-is-additive-only)); an unknown
  code is surfaced as received, not treated as an invalid response. The success body is passed
  through unchanged ([library.md](library.md#surface)).

## Error class and codes

The Node client raises one class, `PidgeyError`, for every failure, with `code`, `message`,
`possiblySent`, `statusCode`, `details`, `smtp` and the retained response body, and adds
client-local codes for failures with no envelope: `CLIENT_CONFIGURATION`, `NETWORK_ERROR`,
`INVALID_RESPONSE` and `ABORTED`.

**Decision:**

- **One class**, `PidgeyError(Exception)`, for every failure of `send` and every configuration
  mistake (parity). Consumers branch on `code`, not on exception types, so the classification stays
  total and one `except PidgeyError` covers everything.
- **Attributes**, all always set (Python has no "absent" property, so `None` stands for none):

  | Attribute | Type | Notes |
  | --- | --- | --- |
  | `code` | `str` | The API's code or a client-local one. |
  | `message` | `str` | |
  | `possibly_sent` | `bool` | Default `False` ([Failure classification](#failure-classification)). |
  | `status_code` | `int \| None` | The envelope's, else the HTTP status. |
  | `details` | | The envelope's validation details, or `None`. |
  | `smtp` | `SmtpReply \| None` | The SMTP reply of the envelope, or `None` ([library.md](library.md#openapi-document)). |
  | `body` | `str \| None` | Set only when a response text was read: the redacted text cut to 4 KiB of UTF-8 without splitting a character ([library.md](library.md#response-body-cap)). |
  | `body_truncated` | `bool` | Set only when a response text was read; whether `body` was cut ([library.md](library.md#response-body-cap)). |

- `str(err)` is `message`; `repr(err)` shows `code` and `message` only, never `body`.
- `code` is a plain `str`, not an `Enum`: an unknown code from the API must pass through as
  received.
- **Client-local codes:** `CLIENT_CONFIGURATION`, `NETWORK_ERROR` and `INVALID_RESPONSE` (as
  Node). **`ABORTED` is dropped**: the sync API has no cancellation signal. New client-local codes
  may be added; that is not breaking.
- **Cause chaining:** a `NETWORK_ERROR` or `INVALID_RESPONSE` built from a Python exception is
  raised `from original`, with the tracebacks of the whole original chain (`__cause__` and
  `__context__`) cleared and the error raised outside the `except` block, so `__cause__` keeps the
  original's type and message (`ConnectionRefusedError`, `ssl.SSLCertVerificationError`,
  `json.JSONDecodeError`, …) for debugging but no `http.client` frame, whose locals hold the
  `Authorization` header (decided by #283, [library.md](library.md#token-secrecy)). The original's message never carries
  the token (it never sees it).
- **Pickling:** `PidgeyError` survives `pickle` with all its attributes (`__reduce__`). Why: a
  Django consumer may raise it inside a Celery task or a multiprocessing worker, where an exception
  with keyword-only constructor arguments fails to unpickle and hides the real error.
- **Interrupts:** `KeyboardInterrupt`, `SystemExit` and other `BaseException`s that are not
  `Exception`s propagate unwrapped, at any phase or during the backoff. Delivery is then unknown,
  as for any interrupted call; the README says so.

**Rejected:** an exception hierarchy (`PidgeyAPIError`, `PidgeyNetworkError`, …): it duplicates
`code`, and code-based branching is what the Node client, the CLI and the docs already teach.
Subclasses can be added later without breaking `except PidgeyError`.

## Failure classification

The Node client marks each failure `possiblySent` when Pidgey may have delivered the message (a
timeout or reset after the request was written, `SMTP_TIMEOUT`, any `SMTP_*` on a `504`,
`SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE`, a `500`, a `5xx` without the envelope, a broken
2xx body), and `false` when the cause proves nothing was sent.

With the chosen HTTP layer, `http.client`, connecting and writing or reading the request are
separate phases, which gives the boundary between not sent and possibly sent
([packaging.md](packaging.md#http-layer)).

**Decision:** `possibly_sent` follows Node's table
([Failure classification](../../clients/nodejs.md#failure-classification)), with the transport
rule replaced by the **phase rule** of the `http.client` layer, which is more precise than Node's
cause-code heuristic.

| Outcome | Code | `possibly_sent` |
| --- | --- | --- |
| Failure in `connect()`: DNS (`socket.gaierror`), refused, unreachable or another `OSError`, connect timeout, TLS handshake or certificate failure (`ssl.SSLError`, `ssl.SSLCertVerificationError`) | `NETWORK_ERROR` | `False` |
| Failure from `request()` on: write error, reset, `http.client.RemoteDisconnected`, `http.client.HTTPException` (bad status line, bad headers), a timeout while writing or waiting for or reading the response (except the header limits of the next row) | `NETWORK_ERROR` | `True` |
| A violation of `http.client`'s header limits: a line too long, or too many headers ([library.md](library.md#response-body-cap)) | `INVALID_RESPONSE`, with no `status_code` | `True` |
| Envelope on a non-2xx | The envelope's `code` | `True` for `SMTP_TIMEOUT`, `SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE`, any `SMTP_*` on a `504`, and any code on a `500`; `False` otherwise |
| Non-2xx without the envelope, status `500`–`599` | `INVALID_RESPONSE`, keeping the status | `True` |
| Non-2xx without the envelope, any other status (1xx, 4xx) | `INVALID_RESPONSE`, keeping the status | `False` |
| Any 3xx | `INVALID_RESPONSE`, keeping the status | `False` |
| 2xx whose body is not a JSON object (invalid UTF-8 is decoded with replacement first) | `INVALID_RESPONSE` | `True` |
| Body over the cap (64 KiB, [library.md](library.md#response-body-cap)), on a 2xx or a 5xx | `INVALID_RESPONSE` | `True` |
| Body over the cap, on any other status | `INVALID_RESPONSE` | `False` |

This deviates from Node, whose per-attempt timeout is always ambiguous: here a timeout during
`connect()` is not, since nothing was written.

## Retry policy and Idempotency-Key

The Node client retries by default (`maxRetries: 2`, exponential backoff from 500 ms capped at
8 s, no jitter), only the unambiguous transient codes unless `retryAmbiguous` is on, and sends
the same `Idempotency-Key` on every attempt of one `send`.

**Decision:** parity with Node's [Retry policy](../../clients/nodejs.md#retry-policy).

- On by default, `max_retries=2` (at most 3 attempts), opt-out with `0`. Every attempt of one
  `send` sends the same body and the same `Idempotency-Key`; the next `send` gets a new key
  ([library.md](library.md#request-headers)).
- **Backoff:** before retry *n*, `min(retry_delay * 2**(n-1), 8.0)` seconds with `time.sleep`, no
  jitter, no `Retry-After` (`/v1` sends none).
- **Decision order,** from `code`, `status_code` and `possibly_sent`, in Node's order:
  1. Never retried: `INVALID_RESPONSE`, `CLIENT_CONFIGURATION`, `SMTP_PROTOCOL_ERROR`,
     `IDEMPOTENCY_KEY_IN_USE`, `IDEMPOTENCY_KEY_REUSED`, `UNKNOWN_INTEGRATION`.
  2. An ambiguous attempt is retried only with `retry_ambiguous=True`.
  3. `NETWORK_ERROR`, `SMTP_CONNECTION_FAILED` and `SMTP_TEMPORARY_FAILURE` are retried.
  4. `SMTP_TIMEOUT` is retried (gated by step 2).
  5. An unknown `SMTP_*` code is retried on a `503` or a `504` (the `504` gated by step 2), not on
     a `502`.
  6. Anything else is not retried.
- **Outcome:** the **last** error is raised, with `possibly_sent=True` if **any** attempt was
  ambiguous.
- **With `total_timeout`:** no backoff wait or new attempt starts if the time remaining cannot
  cover the wait; the last error is then raised, as when the retries run out
  ([library.md](library.md#timeouts-and-redirects)).
- Thanks to the phase rule, the default client (no `retry_ambiguous`) retries every connect
  failure, which Node retries only for the cause codes it recognises.

**Rejected:**

- Jitter: one sender per process, low volume; a thundering herd needs many clients failing at the
  same instant. It can be added later without a breaking change.
- Retries off by default: parity, and the default never risks a duplicate.
