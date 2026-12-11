# Plan: Decide possiblySent for a 500 and for non-2xx answers without the error envelope

Issue: [300-decide-possiblysent-for-a-500-and-for-non-2xx-answers-without-the-error-envelope.md](../../issues/300-decide-possiblysent-for-a-500-and-for-non-2xx-answers-without-the-error-envelope.md)

## Overview

`pidgey-client` will report `possiblySent: true` for a `500` (with or without the error
envelope), for any `5xx` without the envelope, and for a body over 64 KiB on a `5xx`. This matches
the server, which stores a post-send `500` because delivery cannot be ruled out. A `4xx` without
the envelope, any 3xx and a 1xx keep `false`. Codes and the retry policy are unchanged; it ships
as a non-breaking patch. `nodejs` changes the library, its specs, its guide and changelog;
`product-owner` updates the area doc, the Python client spec and the API guide.

## Agents involved

- [nodejs](nodejs.md)
- [product-owner](product-owner.md)

## Shared contracts

The new failure classification rule, worded identically in the code, the area doc, both guides
and the Python spec. `status` is always the **HTTP** status, never the envelope's `statusCode`.

| Outcome | Code | `possiblySent` |
| --- | --- | --- |
| Envelope on a non-2xx | The envelope's `code` | `true` for `SMTP_TIMEOUT`, `SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE`, any `SMTP_*` on a `504`, **and any code on a `500`**; `false` otherwise (including `IDEMPOTENCY_KEY_REUSED`). |
| Non-2xx without the envelope, status `500`–`599` | `INVALID_RESPONSE`, keeping the HTTP status | **`true`** |
| Non-2xx without the envelope, any other status (1xx, 4xx) | `INVALID_RESPONSE`, keeping the HTTP status | `false` |
| Any 3xx | `INVALID_RESPONSE`, keeping the HTTP status | `false` |
| 2xx whose body is not a JSON object | `INVALID_RESPONSE` | `true` |
| Body over 64 KiB, on a 2xx **or a 5xx** | `INVALID_RESPONSE` | `true` |
| Body over 64 KiB, on any other status | `INVALID_RESPONSE` | `false` |

Retry policy: unchanged. `INVALID_RESPONSE` stays never retried; a `500` with an envelope stays
not retried, with or without `retryAmbiguous`. Only the "any attempt was ambiguous" outcome is
affected.

Rationale to quote in the docs: a `500` raised after the SMTP transaction started is stored by
the server because delivery cannot be ruled out, and the client cannot tell it from a `500`
raised before the send; a gateway `5xx` page can come from a proxy that gave up while Pidgey was
still sending. A `4xx` without the envelope comes from something in front of Pidgey that refused
the request before forwarding it.
