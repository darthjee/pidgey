# Python Client: Errors and Retry (spec)

Part of the [Python client spec](../python-client.md). How the library of
[library.md](library.md) reports a failed `send`, and whether it retries.

The model each pending decision starts from is the Node.js library, described as built in
[clients/nodejs.md](../../clients/nodejs.md) (its
[Retry policy](../../clients/nodejs.md#retry-policy),
[`PidgeyError`](../../clients/nodejs.md#pidgeyerror) and
[Failure classification](../../clients/nodejs.md#failure-classification)).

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
  `422 IDEMPOTENCY_KEY_REUSED`, `409 IDEMPOTENCY_KEY_IN_USE`, the `409` connection codes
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
  code is surfaced as received, not treated as an invalid response.

## Error class and codes

The Node client raises one class, `PidgeyError`, for every failure, with `code`, `message`,
`possiblySent`, `statusCode`, `details`, `smtp` and the retained response body, and adds
client-local codes for failures with no envelope: `CLIENT_CONFIGURATION`, `NETWORK_ERROR`,
`INVALID_RESPONSE` and `ABORTED`.

**Pending decision** (#276): which exception class or classes does the client raise, with which attributes, and which client-local codes cover configuration, network and invalid-response failures?

## Failure classification

The Node client marks each failure `possiblySent` when Pidgey may have delivered the message (a
timeout or reset after the request was written, `SMTP_TIMEOUT`, any `SMTP_*` on a `504`,
`SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE`, a broken 2xx body), and `false` when the cause
proves nothing was sent.

With the chosen HTTP layer, `http.client`, connecting and writing or reading the request are
separate phases, which gives the boundary between not sent and possibly sent
([packaging.md](packaging.md#http-layer)).

**Pending decision** (#276): how does the client classify failures as ambiguous or not (a `possiblySent` flag or an equivalent), and which transport failures prove that nothing was sent?

## Retry policy and Idempotency-Key

The Node client retries by default (`maxRetries: 2`, exponential backoff from 500 ms capped at
8 s, no jitter), only the unambiguous transient codes unless `retryAmbiguous` is on, and sends
the same `Idempotency-Key` on every attempt of one `send`.

**Pending decision** (#276): does the client retry by default, which codes does it retry, with what backoff, is an ambiguous failure retried only on opt-in, and is one `Idempotency-Key` sent per `send` across its attempts?
