# Python Client: Library (spec)

Part of the [Python client spec](../python-client.md). The library is the client of one
operation, `POST /v1/messages`, as documented in
[api/endpoints/sending.md](../../api/endpoints/sending.md). Its errors and retries are in
[errors-and-retry.md](errors-and-retry.md); the optional Django backend built on it is in
[django.md](django.md).

The model each pending decision starts from is the Node.js library `pidgey-client`, described
as built in [clients/nodejs.md](../../clients/nodejs.md). Parity is the default proposal, not a
decision: a Python idiom may differ where #276 says so.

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

The Node client is built with required `token` and `baseUrl`, optional `allowInsecureHttp`,
`maxRetries`, `retryDelayMs`, `retryAmbiguous` and `timeoutMs`; its `send` returns the success
body unchanged plus `replayed` ([clients/nodejs.md](../../clients/nodejs.md#options)).

**Pending decision** (#276): what are the constructor options (names, defaults, validation) and the `send` signature and result, and does the client validate the message locally or leave validation to the API?

## Request headers

The Node client sends `Content-Type` and `Accept` as `application/json`, no `Origin`, and an
`Idempotency-Key` on every call: the caller's key or a UUID generated once per `send`
([clients/nodejs.md](../../clients/nodejs.md#sendmessage--signal-idempotencykey-)). Whether it
retries with that key is in [errors-and-retry.md](errors-and-retry.md#retry-policy-and-idempotency-key).

**Pending decision** (#276): which request headers does the client send (an `Idempotency-Key` on every call, a caller key option, a `User-Agent`)?

## Timeouts and redirects

The Node client bounds each attempt with `timeoutMs` (default 30 s) and never follows a
redirect: any 3xx is an error, so the `POST` is not replayed as a `GET` and the token goes to no
other host ([clients/nodejs.md](../../clients/nodejs.md#sendmessage--signal-idempotencykey-)).

The chosen HTTP layer, `http.client`, never follows redirects and supports a per-attempt deadline
through per-phase socket timeouts ([packaging.md](packaging.md#http-layer)).

**Pending decision** (#276): what are the timeouts (connect, read, per attempt, whole call) and their defaults, and how is a redirect handled?

## Cleartext rule

The Node client refuses an `http:` URL on a non-loopback host unless the caller opts in, because
the Bearer token would travel in clear text
([clients/nodejs.md](../../clients/nodejs.md#options)).

**Pending decision** (#276): does the client refuse cleartext `http:` on a non-loopback host without an explicit opt-in, and which hosts count as loopback?

## OpenAPI document

The `/v1` contract is published as the OpenAPI 3.1 document served at `GET /v1/openapi.json`,
the committed file `source/openapi/v1.json`
([api/endpoints/openapi.md](../../api/endpoints/openapi.md)). `/v1` is additive-only, so the
client keeps working as the API grows. The Node client generates its types from the committed
file, never fetches the document at runtime, and checks its fixtures against it in a contract
spec ([clients/nodejs.md](../../clients/nodejs.md#types)). The contract test of the Python
client is in [testing.md](testing.md#tests).

**Pending decision** (#276): how does the client use the OpenAPI document for its types (generated, hand-written, or none), and does it ever read it at runtime?

## Performance and security

The Node client keeps the token out of `console.log(client)` and of every error message,
redacts it from response bodies, reads at most 64 KiB of a response, reuses connections through
the default keep-alive, and keeps no per-call state, so concurrent sends on one client are
independent ([clients/nodejs.md](../../clients/nodejs.md#modules),
[`PidgeyError`](../../clients/nodejs.md#pidgeyerror)).

With the chosen HTTP layer, an `HTTPSConnection` kept for reuse is not thread-safe
([packaging.md](packaging.md#http-layer)).

**Pending decision** (#283): how does the client keep the token out of logs, `repr()` and exception messages, reuse connections, cap response bodies, and behave when one client is shared across threads?
