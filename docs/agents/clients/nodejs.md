# Node.js client (`pidgey-client`)

The library for Pidgey's `/v1` API, in `clients/nodejs/`. It has the working **core**: the
configuration, `send` with its retry policy, `PidgeyError` and the failure classification, its
types generated from the `/v1` OpenAPI document and its contract spec (#250). The CLI that
consumes it is in [cli.md](cli.md); the stack, the Node.js version, versioning and releases of
both packages are in [clients.md](../clients.md).

The library covers one operation, `POST /v1/messages`, as documented in
[api/endpoints/sending.md](../api/endpoints/sending.md). It never calls `GET /v1/openapi.json`
at runtime.

## Usage

```js
import { PidgeyClient, PidgeyError } from 'pidgey-client';

const client = new PidgeyClient({
  token: process.env.PIDGEY_TOKEN, // e.g. pdg_example...
  baseUrl: 'https://pidgey.example.com',
});

const result = await client.send({
  to: 'user@example.com',
  subject: 'Hello',
  text: 'Hi!',
  html: '<p>Hi!</p>',
  integration: 'billing', // optional: which of the token's integrations sends
});
// result: { status: 'sent', smtp: { code: 250, message: 'OK: queued as 1a2b3c' }, replayed: false }

try {
  await client.send({ to: 'user@example.com', subject: 'Hello', text: 'Hi!' });
} catch (error) {
  if (error instanceof PidgeyError) {
    error.statusCode;   // 409
    error.code;         // 'NO_SMTP_CONNECTION'
    error.message;      // from the envelope
    error.details;      // validation details, when present
    error.smtp;         // { code, message } when the SMTP server replied
    error.possiblySent; // true when the message may have been delivered
  }
}

// An optional caller key (same format as the server's), see send() below.
await client.send({ to: 'user@example.com', subject: 'Hello', text: 'Hi!' }, { idempotencyKey: 'order-1234' });
```

## Package

| Field | Value |
| --- | --- |
| Name | `pidgey-client` |
| Version | `0.3.0`, which reaches npm only when its `pidgey-client-v0.3.0` tag is pushed. The first release, `0.1.0`, has been on npm since 2026-11-30 (published by hand). See [Releases](../clients.md#releases). |
| Module system | ESM (`"type": "module"`). |
| Entry point | `exports` maps `.` to `{ "types": "./dist/lib/index.d.ts", "default": "./lib/index.js" }`: the runtime is `lib/index.js` and the declarations are in `dist/`, see [Types](#types). |
| Node.js | `engines.node` is `>=22.12.0`. |
| Published files | The `files` allowlist holds `lib/` (eight modules) and `dist/` (the generated declarations); npm adds `package.json` and `README.md`. |
| Changelog | `CHANGELOG.md`, read by the release gate and not part of the published files, see [Releases](../clients.md#releases). |
| Dependencies | No runtime dependency. Why: the library stays dependency-free to keep its supply chain empty. The type generator and the contract-spec validators are devDependencies, pinned to exact versions (see [Types](#types)). |
| Install scripts | None (`preinstall`, `install`, `postinstall`, `prepare`). Why: nothing runs at the consumer's install. |
| License | MIT. |

`yarn.lock` is committed and the install runs with `--frozen-lockfile`, so a stale lockfile
fails the checks.

## Surface

`lib/index.js` exports `PidgeyClient`, `PidgeyError` and `VERSION`, and nothing else.
`VERSION` is a string literal (`'0.3.0'`) that `specs/lib/Version_spec.js` keeps equal to
`package.json`, since there is no build step to inject it; the CLI prints it in `--version`, and
the library sends it in `User-Agent` ([`send`](#sendmessage--signal-idempotencykey-)).
Every public export carries accurate JSDoc, which references the generated schema types
([Types](#types)).

### Modules

| File | Role |
| --- | --- |
| `lib/index.js` | The public exports. |
| `lib/PidgeyClient.js` | The client: the `send` call, its retry loop and one attempt. Its configuration is in private fields, so the token never shows in `console.log(client)`, `JSON.stringify(client)` or a logger. It keeps no per-call state, so concurrent sends are independent. |
| `lib/PidgeyError.js` | The error class. |
| `lib/config.js` | Option validation, the defaults and the cleartext rule. |
| `lib/retry.js` | The retry policy helpers, internal and not exported: the retry decision, the backoff delay and the abortable wait. |
| `lib/request.js` | The request body whitelist, the idempotency key check and the classification of a `fetch` failure. |
| `lib/response.js` | The capped body read, the redaction, the cut and the mapping of a response to a result or an error. |
| `lib/version.js` | `VERSION`. |

### Options

`new PidgeyClient(options)` validates synchronously and throws `PidgeyError`
`CLIENT_CONFIGURATION`, before any request. `undefined` means "use the default".

| Option | Default | Valid |
| --- | --- | --- |
| `token` | required | A string with a non-whitespace character. |
| `baseUrl` | required | Parses as an absolute URL with the `http:` or `https:` scheme. The endpoint is `<baseUrl>/v1/messages`: a trailing slash is dropped and a path prefix is kept (`https://example.com/pidgey/` sends to `https://example.com/pidgey/v1/messages`). |
| `allowInsecureHttp` | `false` | A boolean. |
| `maxRetries` | `2` | A non-negative integer. At most `maxRetries + 1` attempts per `send`; `0` means exactly one. |
| `retryDelayMs` | `500` | A non-negative integer. The base of the backoff; every wait is capped at 8000 ms, so a larger value waits 8000 ms. |
| `retryAmbiguous` | `false` | A boolean. When `true`, an attempt that may have delivered the message is retried too, at the risk of a duplicate. |
| `timeoutMs` | `30000` | A positive integer. |
| `application` | absent | A string holding one `name/version` product, at most 100 characters, see [Application product](#application-product). |

The error messages never include the token, the URL, the key or the `application` value.

**Cleartext rule.** An `http:` URL on a non-loopback host needs `allowInsecureHttp: true`, because
the Bearer token would travel in clear text. The check runs on the hostname as normalized by URL
parsing, with no DNS lookup: `localhost`, any `127.x.x.x` address and `[::1]` are exempt;
`localhost.`, `*.localhost`, `[::ffff:7f00:1]` and `0.0.0.0` are not. With `https:` the option
has no effect.

- The rejection names the reason (cleartext token), never the token, and not the URL, so
  credentials written as `http://user:pass@host` are never echoed.
- No warning is printed in any case. There is no environment variable for the opt-in; one can
  be added later without a breaking change.
- A redirect cannot downgrade the connection to cleartext: any 3xx is already
  `INVALID_RESPONSE`.
- **Rejected:** staying silent (it leaks the token on a mistyped production URL); a warning only
  (easy to ignore, and a library warning is noise for server consumers); requiring the opt-in
  for loopback too (friction with no gain, since loopback traffic never leaves the host).

#### Application product

`application` names the application that uses the library, so that the server log can tell it
apart. It precedes the library's own product in
[`User-Agent`](#sendmessage--signal-idempotencykey-), which it cannot disable or replace.

- **Grammar.** `name/version`, where each part is a non-empty HTTP token (RFC 9110 `tchar`:
  letters, digits and ``!#$%&'*+-.^_`|~``), separated by exactly one `/`, at most 100 characters
  in total. The version need not be `N.N.N`, and no product name is reserved.
- **Invalid values.** Anything else but `undefined` is a `CLIENT_CONFIGURATION` error, including
  `null`, a non-string, an empty string, any space (nothing is trimmed), several products,
  comments, control characters and non-ASCII characters. The strict grammar rules out header
  injection.
- **No secrets.** The value is sent to the server and logged there
  ([api/endpoints/sending.md](../api/endpoints/sending.md)), so it must hold no secret or
  personal data.
- **Why generic.** Any application can name itself. A CLI-specific flag was rejected for that
  reason.

> Folded from spec `docs/agents/specs/client-version-logging.md` by #404.

### `send(message, { signal, idempotencyKey })`

- **Arguments.** A mistake rejects with `CLIENT_CONFIGURATION` before any request: a message that
  is not a plain object, a message that cannot be serialized as JSON, an `idempotencyKey` outside
  `/^[\x21-\x7E]{1,255}$/`, or a `signal` that is not an `AbortSignal`. A signal that is already
  aborted rejects with `ABORTED` and `possiblySent: false`.
- **Request.** `POST <endpoint>` with `Authorization: Bearer <token>`, `Content-Type` and
  `Accept` as `application/json`, no `Origin`, and an `Idempotency-Key` always sent: the
  caller's key, or a `crypto.randomUUID()` generated once per `send` call. Every attempt,
  retries included, carries `User-Agent: pidgey-client-node/<VERSION>`, or
  `<application> pidgey-client-node/<VERSION>` (one space) when
  [`application`](#application-product) is set. The body holds only
  `to`, `subject`, `text`, `html` (the v1 fields of
  [email/message-scope.md](../email/message-scope.md#v1)) and `integration` (the
  [request selector](../api/endpoints/sending.md#request-selector)), with `undefined` fields omitted and
  no value validated: the API is the only validator (a `400 VALIDATION_FAILED` comes back as a
  `PidgeyError` with `details`), and duplicating its rules would drift. Any other key of the
  message is not sent; supporting a new API field is a client release. The library does not cap
  the size of `text` or `html` either: the API's limits (1 MiB body, 255-character `subject`,
  [api/endpoints/sending.md](../api/endpoints/sending.md#size-limits)) come back as
  `413 HTTP_413` or `400 VALIDATION_FAILED`.
- **Integration selector.** `integration` is a message field, not a `send` option, because it is
  part of the request body (unlike `idempotencyKey`). Omitted, the request is byte-identical to
  one from a client without the field. There is no constructor or environment default: linking a
  token to a single integration already gives that. It requires a Pidgey server with
  integration-selector support (#322); an older server ignores it and sends through the token's
  lowest-id candidate, with no error. An unknown slug rejects with `UNKNOWN_INTEGRATION`
  (`statusCode` 422). The changelog states the server requirement by feature until a release
  gives it a version number.
- **Independent attempts.** Every attempt is a normal request: the client caches nothing about
  the token and does not pre-check the SMTP connection. All the attempts of one `send` carry the
  same `Idempotency-Key`, so an ambiguous retry (only with `retryAmbiguous`) is duplicate-free
  on a server that supports keys ([api/endpoints/sending.md](../api/endpoints/sending.md#idempotency-key));
  a server predating the header ignores it. A caller key lets two separate `send` calls (or two
  processes) deduplicate; it is never echoed in a message.
- **Success.** On a 2xx with a JSON object body, the promise resolves with that body unchanged
  plus `replayed`, `true` only when the response carries `Idempotent-Replayed: true` (a replay
  of a stored answer: nothing was sent by this call). The client does not reshape the body nor
  require fields the API does not promise to keep (a `200` without `smtp` resolves unchanged),
  so a field added by the API reaches the consumer without a client release.
- **Redirects.** `fetch` runs with `redirect: 'manual'`. A 3xx is never followed, so the `POST`
  is not replayed as a `GET` and the token goes to no other host. It rejects with
  `INVALID_RESPONSE`, keeping its `statusCode`, with `possiblySent: false`. `redirect: 'error'`
  was not used because it surfaces the redirect as a network error without a status.
- **Retries.** See [Retry policy](#retry-policy).
- **Abort and timeout.** The caller's signal and a per-attempt timer (`timeoutMs`) are combined
  with `AbortSignal.any`, and the timer is cleared when the attempt ends. Aborting cancels the
  attempt in flight and any backoff wait. See [Failure classification](#failure-classification).

**Worst-case duration.** `timeoutMs` bounds each attempt, not the whole call: with the defaults
a call can take about 91.5 s (3 attempts of 30 s, plus 0.5 s and 1 s of backoff), reached only
by retried, unambiguous failures that each run to the timeout. There is no overall-deadline
option: the usage guide ([sending.md](../../guides/pidgey-nodejs/sending.md#timeouts)) shows
`send(msg, { signal: AbortSignal.timeout(ms) })` to bound the whole call. **Rejected:** a
`deadlineMs` option (it duplicates `AbortSignal`); lower default timeouts (they would cut
legitimate slow SMTP sends into ambiguous errors).

**Connections.** The library uses Node's global `fetch` dispatcher as is, with its default
keep-alive, so connections are reused across sends; the usage guide
([sending.md](../../guides/pidgey-nodejs/sending.md#connections)) says so, and that undici's
`setGlobalDispatcher` tunes this process-wide. There is no custom `Agent` (it would need the
`undici` package, breaking the zero-runtime-dependency rule) and no custom `fetch` option
(rejected: API surface nobody needs yet).

### Retry policy

`send` runs the attempt in a loop of at most `maxRetries + 1` attempts. Every attempt sends the
same body and the same `Idempotency-Key`; the next `send` call gets a new key. Retries are on by
default and opt-out (`maxRetries: 0`).

**Why by code.** The decision reads Pidgey's `error.code`, not the HTTP status alone: `502` mixes
a transient failure (`SMTP_CONNECTION_FAILED`) with permanent ones (`SMTP_REJECTED`,
`SMTP_AUTH_FAILED`, `SMTP_TLS_FAILED`) ([email/failures.md](../email/failures.md#codes)). A
validation error, a bad token, a missing SMTP connection or a refused credential will not fix
itself, and retrying multiplies the load, so every `400`, `401`, `403`, `409`, `413`, `415`,
`422`, `429` (`/v1` does not rate limit today), `500` and 3xx is final.

**Decision.** `lib/retry.js` decides from the error's `code`, `statusCode` and `possiblySent`,
never from the raw `smtp` reply, in this order:

1. Never retried, whatever the options: `INVALID_RESPONSE`, `ABORTED`, `CLIENT_CONFIGURATION`,
   `SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE`, `IDEMPOTENCY_KEY_REUSED` and
   `UNKNOWN_INTEGRATION`.
2. An ambiguous attempt (`possiblySent: true`) is retried only when `retryAmbiguous` is on. This
   is what keeps the default client from ever causing a duplicate.
3. `NETWORK_ERROR`, `SMTP_CONNECTION_FAILED` and `SMTP_TEMPORARY_FAILURE` are retried.
4. `SMTP_TIMEOUT` is retried; it is always ambiguous, so step 2 already needs `retryAmbiguous`.
5. An unknown `SMTP_*` code (one outside the seven the specs name: `SMTP_CONNECTION_FAILED`,
   `SMTP_TEMPORARY_FAILURE`, `SMTP_TIMEOUT`, `SMTP_REJECTED`, `SMTP_AUTH_FAILED`,
   `SMTP_TLS_FAILED` and `SMTP_PROTOCOL_ERROR`) is retried on a `503` or a `504` (the `504` is
   ambiguous, so step 2 gates it); a `502` or any other status is not. A known code that is not
   in steps 3 and 4, such as `SMTP_REJECTED`, falls to step 6.
6. Anything else is not retried.

**Safe by default.** `retryAmbiguous` stays `false` even though every call sends an
`Idempotency-Key`, because the client cannot detect whether the server supports keys. With the
option on, an ambiguous `NETWORK_ERROR` retry is duplicate-free on a server that supports keys
(the server replays the stored answer, or answers `409 IDEMPOTENCY_KEY_IN_USE` while the first
request still runs), while a retry after `SMTP_TIMEOUT` gets the **stored `504` replayed**, not a
second send: SMTP has no idempotency, so a key cannot make a timeout after the final `.` safe to
re-send. `SMTP_PROTOCOL_ERROR` is never retried because it may happen after `DATA`: a retry
risks a duplicate for no likely gain.

**Backoff.** Before retry *n* (1-based) the loop waits `min(retryDelayMs * 2^(n-1), 8000)` ms, so
the defaults wait 500, 1000, 2000... ms. The cap applies to the first wait too: a `retryDelayMs`
of `10000` waits 8000 ms. The wait is a timer the caller's signal cancels, and a signal that is
already aborted rejects at once. No jitter is added and no `Retry-After` is read (`/v1` sends
none).

**Outcome.**

- When a failure is not retried, or the retries run out, `send` rejects with the **last** error.
  Its `possiblySent` is `true` if **any** attempt was ambiguous.
- A caller abort during the backoff rejects with a new `ABORTED` error, with no further attempt.
  Its `possiblySent` is `true` only when an earlier attempt was ambiguous.
- The per-attempt timeout restarts with each attempt; a timeout is an ambiguous `NETWORK_ERROR`,
  so it is retried only with `retryAmbiguous`.

### `PidgeyError`

Every failure of `send` and every configuration mistake rejects with this single class. A
result object was rejected: it would hide the difference between a transport failure and an
application failure. `extends Error`, with `name = 'PidgeyError'`. Fields:

| Field | Notes |
| --- | --- |
| `code`, `message`, `possiblySent` | Always present and enumerable. `possiblySent` is a boolean that defaults to `false`. |
| `statusCode`, `details`, `smtp` | Enumerable and **absent** (not `undefined`) when there is none. `statusCode` is the envelope's, else the HTTP status. |
| `body`, `bodyTruncated` | **Non-enumerable**, read-only, set only when a response text was read, so `JSON.stringify`, `util.inspect` and enumerating loggers do not print them. |

**Client-local codes.** Transport and configuration failures have no envelope, so they get
stable codes, outside the API's taxonomy: the classification stays total and consumers never
inspect exception types. New client-local codes may be added; that is not breaking.

| Code | When | Retried |
| --- | --- | --- |
| `CLIENT_CONFIGURATION` | A configuration or argument mistake ([Options](#options), [`send`](#sendmessage--signal-idempotencykey-)). No request is made; `possiblySent: false`. | never |
| `NETWORK_ERROR` | DNS failure, refused connection, reset, TLS failure, the per-attempt timeout. | see [Retry policy](#retry-policy) |
| `INVALID_RESPONSE` | A body without the envelope on a non-2xx, a non-JSON-object body on a 2xx, a body over 64 KiB, any 3xx. Keeps the HTTP status. | never |
| `ABORTED` | The caller's signal fired, before or during an attempt or during the backoff. | never |

`statusCode` and `body` are absent for `CLIENT_CONFIGURATION`, `ABORTED` and `NETWORK_ERROR`,
which have no HTTP response.

**Response body.** Every response is read up to 64 KiB of bytes after decompression: a
`Content-Length` above the cap is refused without reading, and a longer stream cancels the read.
Invalid UTF-8 becomes replacement characters. The token is redacted from the whole text with
`[redacted]` **before** the cut and before the JSON parse, so it is absent from `message`,
`details`, `smtp` and `body`. Both the configured token and its trimmed form (`fetch` strips
header whitespace) are matched, the longer first; encoded forms are not. `body` keeps the
redacted text cut to 4 KiB of UTF-8 without splitting a character, and `bodyTruncated` says
whether it was cut.

- **Why caps and redaction.** Pidgey's own bodies are already safe: `error.smtp.message` is
  redacted, sanitized and capped ([email/failures.md](../email/failures.md#echo-redaction)),
  `details` hold rule messages, and the token is never echoed. The cap and the redaction guard
  against bodies that do not come from Pidgey: a proxy page, or a wrong `baseUrl` pointing at a
  server that reflects request headers.
- **Logging.** A serializer that enumerates own property names (for example `serialize-error`)
  would include `body`, which is why it is redacted and capped anyway; `err.body` still works
  when read on purpose. The CLI never prints it.
- **Rejected:** no caps (a broken or hostile server could push unbounded memory into the
  client); keeping only the parsed envelope (it loses the proxy page needed to diagnose); a
  custom `toJSON` or `util.inspect.custom` (more code, and logger serializers bypass it).

### Failure classification

| Outcome | Code | `possiblySent` |
| --- | --- | --- |
| Envelope `{ error: { code, message } }` on a non-2xx | The envelope's `code` | `true` for `SMTP_TIMEOUT`, `SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE`, any `SMTP_*` on a `504`, and any code on a `500`; `false` otherwise (including `IDEMPOTENCY_KEY_REUSED`). |
| Non-2xx without the envelope (not JSON, or no `error.code` and `error.message`), status `500`–`599` | `INVALID_RESPONSE`, keeping the HTTP status | `true` |
| Non-2xx without the envelope, any other status (1xx, 4xx) | `INVALID_RESPONSE`, keeping the HTTP status | `false` |
| Any 3xx | `INVALID_RESPONSE`, keeping the HTTP status | `false` |
| 2xx whose body is not a JSON object | `INVALID_RESPONSE` | `true` |
| Body over 64 KiB, on a 2xx or a 5xx | `INVALID_RESPONSE` | `true` |
| Body over 64 KiB, on any other status | `INVALID_RESPONSE` | `false` |
| The caller's signal fires during `fetch` or the body read | `ABORTED` | `true` (the status is not consulted) |
| The per-attempt timeout fires | `NETWORK_ERROR` | `true` |
| Any other `fetch` or read failure | `NETWORK_ERROR` | `true`, unless the cause proves nothing was sent |

A caller abort wins over the timeout when both fired. **`NETWORK_ERROR` cause-code rule.**
`fetch` does not say whether the request was written, so the first string `code` along the
`cause` chain (at most 8 levels) decides. `possiblySent` is `false` only for `ECONNREFUSED`,
`ENOTFOUND`, `EAI_AGAIN`, `EHOSTUNREACH`, `ENETUNREACH`, `DEPTH_ZERO_SELF_SIGNED_CERT`,
`UNABLE_TO_VERIFY_LEAF_SIGNATURE` and the TLS or certificate codes (`ERR_TLS_*`, `ERR_SSL_*`,
`CERT_*`, `*_CERT_*`). Everything else, such as `ECONNRESET`, `UND_ERR_SOCKET` or a failure
with no code, is ambiguous. This errs on the safe side.

A failure is ambiguous (`possiblySent: true`) when Pidgey may have delivered the message: a
timeout or a reset after the request was written; `SMTP_TIMEOUT` (a timeout after the final `.`
does not prove non-delivery, [email/failures.md](../email/failures.md#classification-rules)); any
`SMTP_*` on a `504`; `SMTP_PROTOCOL_ERROR` (it may happen after `DATA`); a `500`, with any code
(the server stores a `500` raised after the SMTP transaction started because delivery cannot be
ruled out, [api/endpoints/sending.md](../api/endpoints/sending.md), and the client cannot tell it
from a `500` raised before the send); a `5xx` without the envelope or with a body over 64 KiB (a
gateway page can come from a proxy that gave up while Pidgey was still sending); a broken 2xx
body; and an abort after the request was dispatched. The `ABORTED` rule is deliberately broad: an
abort while reading the body of an already-received `400`, `401`, `403` or `409` reports `true`
too, which errs on the safe side and needs no status check.

The rule reads the **HTTP** status, never the envelope's `statusCode`. A `4xx` without the
envelope (a `404` from a wrong `baseUrl`, a `413` from a proxy's body limit, a `403` from a WAF)
stays `false`: it comes from something in front of Pidgey that refused the request before
forwarding it. A `500` from the gate (a database error before any send) is a false positive,
accepted: repeating with the same `idempotencyKey` is safe, since the key was never reserved.
**Rejected:** `true` for every response without the envelope (it would flag a wrong `baseUrl` as
possibly sent); `false` for a `500` and every response without the envelope (it contradicts the
server, and a caller who trusts the flag and sends again may deliver twice).

### Forward compatibility

- The success body is passed through unchanged ([`send`](#sendmessage--signal-idempotencykey-)).
- An unknown `SMTP_*` code follows its status in the [retry policy](#retry-policy): retried on
  `503`, retried on `504` only with `retryAmbiguous`, not retried on `502`.
- Any other unknown code is surfaced as received and never retried.

### Runtime constraints

The library uses no Node-only API beyond `fetch` and `AbortSignal`, so a later browser target
(out of scope, see [clients.md](../clients.md#scope)) is possible without a rewrite.

### Specs layout

The specs mirror `lib/` under `clients/nodejs/specs/lib/`, plus shared helpers and the contract:

- `config_spec.js`, `request_spec.js`, `retry_spec.js` (the decision, the backoff delay and the
  abortable wait), `response_spec.js` (the body read, redaction and cut),
  `response_map_spec.js` (the mapping of a response) and `Version_spec.js`;
- `index_spec.js`, `PidgeyClient_spec.js`, `PidgeyClientSend_spec.js`,
  `PidgeyClientSendAbort_spec.js`, `RetryPolicy_spec.js` (the retry loop end to end against
  `TestServer`) and `PidgeyError_spec.js`;
- `specs/contract/OpenApi_spec.js` and `specs/support/Fixtures.js`, see
  [Contract spec](#contract-spec), and `specs/types/consumer.ts`, see
  [Consumer fixture](#consumer-fixture);
- `specs/integration/Send_spec.js`, the end-to-end spec against a real Pidgey, run by
  `yarn test:integration` only ([clients.md](../clients.md#integration));
- `specs/support/TestServer.js`, a scripted in-process `node:http` server on `127.0.0.1` with
  port `0`: it records the requests and answers from a script (JSON or raw bodies, gzip,
  delays, a destroyed socket, a stalled body). The specs use real `fetch` against it.

The coverage threshold is 100 %, over every file of `lib/`.

## Types

The library ships TypeScript declarations for its public surface. The schema types come from
the `/v1` OpenAPI document, the single source of truth, instead of being written by hand: the
declarations cannot drift from the API the document describes. The library itself stays plain
JavaScript with JSDoc, and keeps zero runtime dependencies.

**Generated schema types.** `clients/nodejs/types/v1.ts` is generated from
`source/openapi/v1.json` and **committed**. `yarn generate:types` rewrites it with
`openapi-typescript`. Rules:

- a change to the `/v1` document (the contract is additive-only, see
  [api/endpoints/openapi.md](../api/endpoints/openapi.md#v1-is-additive-only)) needs a regeneration, in
  the same change set: run `yarn generate:types` and commit the result;
- never edit `types/v1.ts` by hand;
- `openapi-typescript`, `ajv` and `ajv-formats` are pinned to exact versions in `package.json`.
  Why: the up-to-date check below compares the generator output byte for byte, so a floating
  generator version would fail it without any change to the document.

Only the types are generated. Generating the whole client (`openapi-generator` and similar) was
rejected: generated clients bring runtime dependencies and a generic shape, while the retry and
error classification are hand-designed. The CLI consumes the library's declarations and has no
OpenAPI step of its own.

**Use in the JSDoc.** The public JSDoc references the generated schemas
(`import('../types/v1.js').components['schemas'][...]`): `send`'s message is
`SendMessageRequest`, its result is `SendMessageResponse & { replayed: boolean }`, and the
`smtp` field of `PidgeyError` is `SmtpReply`. The runtime validation of `send` is unchanged,
because it takes untrusted input: where a field is `unknown` to the validation, an internal type
is kept, so the public signature stays the generated one.

**Declaration build.** `yarn build:types` runs `rm -rf dist && tsc -p tsconfig.build.json`.
`tsconfig.build.json` emits declarations only (`allowJs`, `declaration`, `emitDeclarationOnly`,
`strict`, `nodenext`) for `lib/` and `types/` into the git-ignored `dist/`: `dist/lib/*.d.ts`
and `dist/types/v1.d.ts`. The `types/` declaration is emitted so that the relative
`../types/v1.js` imports inside the `lib` declarations resolve inside the tarball. There is no
`prepack` hook, because both the smoke test and the release scripts pack with
`--ignore-scripts`: `checks.sh` and `release_pack.sh` build explicitly instead
([Checks](../clients.md#checks), [Releases](../clients.md#releases)). `dist/` is ignored
through `clients/*/dist/` in the root `.gitignore` and by ESLint, and is listed in
`pack-files.txt`: every emitted `.d.ts` is an expected file of the pack check.

**Typecheck versus build.** `yarn typecheck` (JSDoc check, no emit) and `yarn build:types`
(emit) are separate scripts. The typecheck resolves the generated types through the committed
`types/v1.ts`; it needs no build.

### Contract spec

`specs/contract/OpenApi_spec.js` ties the client and the specs to the document, with `ajv`
(draft 2020-12, with `ajv-formats` for `date-time`; `strict: false` so the OpenAPI keywords
such as `example` are tolerated). It reads the document from `../../source/openapi/v1.json`,
relative to the library, so the document must be reachable there: in CI the whole repository is
checked out, and in the `clients` compose service `source/openapi` is mounted read-only
([docker/volumes.md](../docker/volumes.md)). It checks that:

- **Request bodies:** what `send` puts on the wire (text only, html only, both, with
  `integration`, and with an `idempotencyKey`), recorded by `TestServer`, validates against `SendMessageRequest`, and the
  `Idempotency-Key` header matches the document's header schema;
- **Response fixtures:** every shared fixture validates against the schema the document gives
  its status in the `POST /v1/messages` responses;
- **Generated types:** regenerating `types/v1.ts` in memory (the `openapi-typescript` Node API,
  with the options of `yarn generate:types`) equals the committed file. The failure message says
  to run `yarn generate:types`.

**Shared fixtures.** `specs/support/Fixtures.js` exports the valid response bodies the specs
use (the `200` success body and one error envelope per documented status and code), each with
its HTTP status so the contract spec can pick the schema. The `PidgeyClientSend`,
`PidgeyClientSendAbort`, `RetryPolicy` and `RetryPolicyAbort` specs use them. **Rule:** a body
that is off-contract on purpose stays inline in the spec, with a name that says so (an extra
field such as `queueId`, a missing `smtp`, an unknown code, a non-JSON body); every other
response body of a spec comes from `Fixtures.js`, so the contract spec covers it.

### Consumer fixture

`specs/types/consumer.ts` is a strict TypeScript consumer of the installed package, with positive
usage only: it imports `PidgeyClient`, `PidgeyError` and `VERSION` from `pidgey-client`,
builds the client with every option, calls `send` with and without `signal` and
`idempotencyKey`, reads `status`, `smtp.code` and `replayed` into explicitly typed variables and
narrows a caught error with `instanceof PidgeyError`. It imports only `pidgey-client`, so it
needs no `@types/node`. It is never executed: Jasmine does not pick it up (it is not
`*_spec.js`) and ESLint does not lint `.ts`. The pack smoke test type-checks it against the
installed tarball ([Pack smoke test](#pack-smoke-test)); that check is what proves the
`exports` `types` condition and the declarations in `dist/`. The check runs against the
installed tarball, not the in-repo declarations, so a `.d.ts` missing from `files` fails too.
Not adopted: `@ts-expect-error` negative cases and a CommonJS consumer fixture. Accepted gap:
declarations degraded to `any` would still compile.

## Scripts

Run from `clients/nodejs/`. Each one exits non-zero on failure.

| Script | Does |
| --- | --- |
| `yarn lint` | ESLint over `lib` and `specs`. |
| `yarn typecheck` | `tsc --allowJs --checkJs --noEmit` over `lib`: the JSDoc types are checked, nothing is emitted. |
| `yarn generate:types` | Regenerates `types/v1.ts` from `../../source/openapi/v1.json`. Run it after a `/v1` document change and commit the result. |
| `yarn build:types` | `rm -rf dist && tsc -p tsconfig.build.json`: emits the `.d.ts` declarations into `dist/`. Run by `checks.sh` before the pack check, and by `release_pack.sh` before the release pack. |
| `yarn test` | Jasmine over `specs/` (the directories of the unit and contract specs, not `specs/integration/`), files named `*_spec.js`. |
| `yarn coverage` | `c8` running Jasmine over the same specs. Writes `coverage/lcov.info` and **fails below 100 %** of lines, branches, functions and statements, over every file of `lib/` (also those no spec loads). |
| `yarn test:integration` | Jasmine over `specs/integration/` only: `Send_spec.js` sends through the library against a real Pidgey and checks the delivery in Mailpit. Skipped without the `PIDGEY_INTEGRATION_*` environment; see [clients.md](../clients.md#integration). Never part of the coverage. |

The 100 % threshold applies from the first commit, so no later change retrofits it onto
merged code.

## Pack check

The package must publish exactly the files it declares, the emitted `dist/` declarations included, so `checks.sh` runs `yarn build:types` before this check. `clients/nodejs/pack-files.txt` is
the committed list of expected files: one path per line, sorted with `LC_ALL=C sort`, no blank
or comment lines. The check compares it with the `files[].path` values of
`npm pack --dry-run --json`; any file added or missing fails the checks and prints the diff.
Why: an allowlist alone does not stop a file from slipping into the tarball unnoticed, such as
a secret or a spec.

When the package legitimately gains or loses a published file, regenerate the list from
`clients/nodejs/` and review the diff by hand:

```sh
npm pack --dry-run --json \
  | node -e 'let s="";process.stdin.on("data",d=>s+=d).on("end",()=>{for(const f of JSON.parse(s)[0].files)console.log(f.path)})' \
  | LC_ALL=C sort > pack-files.txt
```

If an unexpected file appears, narrow `files` instead of accepting it in the list.

The [release scripts](../clients.md#releases) compare the same list with the files of the
tarball they actually pack, so a release cannot ship a file the list does not name.

## Pack smoke test

`clients/scripts/smoke_test.sh` runs once per `checks.sh`, after every package has passed. It
packs this library, packs the CLI with `pack_cli.sh` ([cli.md](cli.md#the-dependency-on-the-library))
and installs both tarballs in an empty project, offline and with `--ignore-scripts`. For the
library it asserts what a consumer gets from the tarball: `import { PidgeyClient, PidgeyError }
from 'pidgey-client'` resolves through the `exports` map, and `require('pidgey-client')` works
(`require(esm)`, available from the floor Node.js 22.12), and that `consumer.ts` type-checks
against the installed package (`strict`, `nodenext`, `skipLibCheck: false`, no `@types/node`), so a
wrong `types` path in `exports` or a broken declaration fails it. It also asserts the CLI's packed
dependency range and its `--version` output, which is the library's `VERSION` as installed from
the tarball. What it checks is listed in [clients.md](../clients.md#checks).

**Bumping the library `version`.** The change also adds the `## X.Y.Z` heading to
`CHANGELOG.md`, or the checks fail ([clients.md](../clients.md#checks)).

The CLI's `yarn.lock` records the `file:../nodejs` entry with the library version
(`"pidgey-client@file:../nodejs": version "<x>"`). Checked with Yarn 1.22: after a bump,
`yarn install --frozen-lockfile` in `clients/cli/` still **passes** and leaves the lockfile as
it was, so a stale entry does not fail the checks. Refresh it in the same change anyway, with a
plain `yarn install` in `clients/cli/` (in the compose `clients` service), so the lockfile does
not drift. `scripts/bump-version.sh nodejs-client` already rewrites that entry. The packed range
follows `package.json` on its own, with no manual edit.

## Commands

| Command | Does |
| --- | --- |
| `make clients-checks` | Runs `checks.sh` in the compose `clients` service. `make tests` runs it too. |
| `docker compose run --rm clients clients/scripts/checks.sh` | The same, without `make`. |
| `docker compose run --rm clients sh -c "cd clients/nodejs && yarn <lint\|typecheck\|test\|coverage\|generate:types\|build:types>"` | One script on its own. |

The `clients` service is described in [docker/compose.md](../docker/compose.md); it mounts
`source/openapi` read-only, which the contract spec and `yarn generate:types` read.

## CI

The job `clients_checks` runs `clients/scripts/checks.sh` as a matrix over two Node.js
images:

- the floor, `cimg/node:22.12.0`, which proves the `engines` promise;
- the current one, `darthjee/circleci_node:0.2.1`, the image of the other check jobs.

It runs on every branch and tag, in parallel with the other check jobs, and `coverage_final`
requires it. Only the current-version instance uploads coverage to Codacy: `clients/nodejs/coverage/lcov.info`
with the prefix `clients/nodejs`, then `clients/cli/coverage/lcov.info` with the prefix
`clients/cli` ([cli.md](cli.md#ci)). The job also runs the smoke test and the release script
tests (through `checks.sh`) and then asserts that the working tree is unchanged. The clients
are not deployed, so no deploy job requires it; the pack jobs of a client release do. A
`pidgey-client-v*` tag also runs the release jobs `pack_client` and `publish_client`
([clients.md](../clients.md#releases)). See [deployment/pipeline.md](../deployment/pipeline.md).
