# Errors

**Minimum version:** `pidgey-client` `0.1.0` on Python 3.11 or later.

Every failure of `send`, and every bad option, is a `PidgeyError`.
This page covers its fields, the codes the library adds, what `possibly_sent` means and what is retried.
What each code of the server means is listed in [errors of the API guide](../pidgey-api/errors.md#statuses-of-post-v1messages).

## Prerequisites

| Requirement | Detail |
| --- | --- |
| A configured client | See [Sending a message](./sending.md#quick-start). |
| The token in `os.environ["PIDGEY_TOKEN"]` | See [Authentication](./authentication.md). |
| A reachable Pidgey over HTTPS | The examples use `https://pidgey.example.com`; replace it with your own host. |

## Quick Start

Catch `PidgeyError` and read `code`. Here no SMTP connection is available for the token:

```python
import os

from pidgey_client import PidgeyClient, PidgeyError

with PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com"
) as client:
    try:
        client.send(to="alice@example.com", subject="Hello", text="Hi!")
    except PidgeyError as error:
        print(error.status_code, error.code, error.possibly_sent)
        print(error.message)
```

Expected output (with `PIDGEY_TOKEN` holding a token with no SMTP connection available, for example of an organization without an active one):

```text
409 NO_SMTP_CONNECTION False
No SMTP connection is available for this API token
```

**Do not:** branch on `error.message`; branch on `error.code`.

## The PidgeyError fields

`PidgeyError` extends `Exception`. Every attribute is always there; one that does not apply is `None` (or `False`).

| Attribute | Type | Content |
| --- | --- | --- |
| `code` | `str` | The `error.code` of the API, or a [client-local code](#client-local-codes). |
| `message` | `str` | A human-readable description, also the value of `str(error)`. It never contains the token. |
| `possibly_sent` | `bool` | Whether the message may have been delivered, see [possibly_sent](#possibly_sent). |
| `status_code` | `int` or `None` | The status of the answer; `None` when there was no answer. |
| `details` | `list` or `None` | Validation details, one entry per failed rule. |
| `smtp` | `dict` or `None` | `{"code": ..., "message": ...}`: the reply of the SMTP server. |
| `body` | `str` or `None` | The start of the response text, when the answer is an error and its body was read: the token redacted, at most 4 KiB. |
| `body_truncated` | `bool` | `True` when `body` was cut. |

`repr(error)` shows `code` and `message` only. A `PidgeyError` can be pickled, so it travels back from a worker process.

For a failure without an answer of the API, `error.__cause__` may hold the underlying exception (for example an `OSError`, a `TimeoutError` or an `ssl.SSLError`), without its traceback.

A refused value comes with `details`:

```python
import os

from pidgey_client import PidgeyClient, PidgeyError

with PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com"
) as client:
    try:
        client.send(to="not-an-address", subject="Hello", text="Hi!")
    except PidgeyError as error:
        print(repr(error))
        print(error.status_code, error.details)
```

Expected output:

```text
PidgeyError(code='VALIDATION_FAILED', message='to must be an email')
400 ['to must be an email']
```

**Do not:** write `error.body`, or `vars(error)`, to a log by habit; the body holds whatever the other side answered.

## Client-local codes

Some failures have no answer of the API to take a code from. The library gives them its own:

| Code | Meaning |
| --- | --- |
| `CLIENT_CONFIGURATION` | An invalid option, argument of `send` or idempotency key. No request was made. |
| `NETWORK_ERROR` | No usable answer: the connection failed, or a request ran out of time. |
| `INVALID_RESPONSE` | The answer is not one of the Pidgey API: no error envelope, a success body that is not a JSON object, headers over the limits of the HTTP client, a body over 64 KiB or a redirect. |

New client-local codes may be added in a release, and the server may add codes of its own. Do not treat the codes you know as a closed set: give your handler a default branch.

An invalid option raises from the constructor:

```python
import os

from pidgey_client import PidgeyClient, PidgeyError

try:
    PidgeyClient(
        token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com", max_retries=-1
    )
except PidgeyError as error:
    print(error.code, error.possibly_sent)
    print(error.message)
```

Expected output:

```text
CLIENT_CONFIGURATION False
max_retries must be a non-negative int
```

### Exceptions that are not a PidgeyError

A `KeyboardInterrupt`, `SystemExit` or any other exception that is not an `Exception` propagates as is, from the request or from a wait between attempts. Delivery is then unknown. A missing or unknown argument of `send` or of the constructor is Python's `TypeError`.

**Do not:** catch a `PidgeyError` and ignore the codes you did not expect.

## Redirects

A 3xx is never followed: following it would send your token to another host. The call raises `INVALID_RESPONSE`, keeping the `status_code` of the redirect. Fix `base_url`.

```python
import os

from pidgey_client import PidgeyClient, PidgeyError

with PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com"
) as client:
    try:
        client.send(to="alice@example.com", subject="Hello", text="Hi!")
    except PidgeyError as error:
        print(error.code, error.status_code, error.possibly_sent)
        print(error.message)
```

Expected output (when the address in `base_url` answers with a `301` redirect):

```text
INVALID_RESPONSE 301 False
The API answered a redirect, which is not followed.
```

**Do not:** point `base_url` at an address that redirects.

## possibly_sent

| Value | Meaning | Examples |
| --- | --- | --- |
| `True` | The call failed, but the message may have been delivered. | A request that timed out or lost its connection after it was written, an SMTP timeout or protocol error, a request still in progress under the same key, a `500`, a `5xx` answer without the error envelope, a success answer that cannot be read. |
| `False` | The library does not classify the failure as a possible delivery. | A refused option, a validation error, a connection that could not be opened (refused, unknown host, TLS failure), a `4xx` answer without the error envelope, a redirect. |

A gateway page of a proxy is a `5xx` without the error envelope: the proxy may have given up while Pidgey was still sending, so it reports `True`.

| Answer | `code` | `possibly_sent` |
| --- | --- | --- |
| The connection could not be opened | `NETWORK_ERROR` | `False` |
| The connection failed or timed out after the request was written | `NETWORK_ERROR` | `True` |
| A `500` with the error envelope | The envelope's `code` | `True` |
| `SMTP_TIMEOUT`, `SMTP_PROTOCOL_ERROR`, `IDEMPOTENCY_KEY_IN_USE`, or an `SMTP_*` code on a `504` | The envelope's `code` | `True` |
| Any other error envelope | The envelope's `code` | `False` |
| A `5xx` without the error envelope, or with a body over 64 KiB | `INVALID_RESPONSE` | `True` |
| A `4xx` (or 1xx) without the error envelope, or with a body over 64 KiB | `INVALID_RESPONSE` | `False` |
| A redirect (3xx) | `INVALID_RESPONSE` | `False` |
| A `2xx` whose body is not a JSON object, or is over 64 KiB | `INVALID_RESPONSE` | `True` |
| Response headers over the limits of the HTTP client | `INVALID_RESPONSE` | `True` |

When a call made several attempts, `possibly_sent` is `True` if **any** of them may have delivered the message, not only the last one.

| Scenario | Option |
| --- | --- |
| `possibly_sent` is `False` and the cause is fixed | Send again. |
| `possibly_sent` is `True` and you want to try again | Repeat with the same [`idempotency_key`](./idempotency.md), or record the outcome as unknown. |

**Do not:** send again under a new key when `possibly_sent` is `True`, unless a duplicate is acceptable.

## Retries

`send` retries on its own, at most `max_retries` times. Which failures it retries depends on their category:

| Category | What it is | Retried |
| --- | --- | --- |
| Transient | A failure that delivered nothing and may pass: a connection that could not be opened, `SMTP_CONNECTION_FAILED`, `SMTP_TEMPORARY_FAILURE`, an `SMTP_*` code this version does not know on a `503`. | By default. |
| Ambiguous | A temporary failure that may have delivered the message: a connection that failed after the request was written, `SMTP_TIMEOUT`, an unknown `SMTP_*` code on a `504`. | Only with `retry_ambiguous=True`. |
| Everything else | A refusal that will not fix itself, an answer that cannot be trusted or a configuration mistake. For example `VALIDATION_FAILED`, `SMTP_REJECTED`, `SMTP_AUTH_FAILED`, `SMTP_TLS_FAILED`, `SMTP_PROTOCOL_ERROR`, `UNKNOWN_INTEGRATION`, `IDEMPOTENCY_KEY_IN_USE`, `IDEMPOTENCY_KEY_REUSED`, a `500` or an `INVALID_RESPONSE`. | Never, whatever the options. |

Not every failure with `possibly_sent=True` is in the ambiguous category: some, such as an SMTP protocol error, a `500` or an answer without the error envelope, are never retried.

The code-by-code statement of this policy is in [building a client](../pidgey-api/building-a-client.md#decide-by-error-code).

With `retry_ambiguous=True` you accept the risk of a duplicate email. It is off by default, so the default client retries only what delivered nothing. Turn it on only when an occasional duplicate is better than a lost message.

| Option | Effect on retries |
| --- | --- |
| `max_retries` | Limits how many times a call retries (default `2`). |
| `retry_ambiguous` | Adds the ambiguous category (default `False`). |
| `retry_delay` | Seconds waited before the first retry (default `0.5`). It doubles before each further one, without jitter, and every wait is capped at 8 s, the first included: `min(retry_delay * 2 ** (n - 1), 8)` before retry `n`. |

Every attempt sends the same body and the same `Idempotency-Key`. When Pidgey already holds the answer for that key, it replays it instead of sending again, and `replayed` is `True`. When the retries stop, the error of the last attempt is raised. For the total duration, see [Timeouts](./sending.md#timeouts).

**Do not:** wrap `send` in a retry loop of your own without reusing the same `idempotency_key`.

## Quick reference

| Question | Read |
| --- | --- |
| What failed? | `error.code` |
| Which HTTP status? | `error.status_code` |
| Which values were refused? | `error.details` |
| What did the SMTP server say? | `error.smtp` |
| Could it have been delivered? | `error.possibly_sent` |
| What exactly came back? | `error.body`, `error.body_truncated` |

## Limitations

- The library has no hook or log of its retries: you see the outcome of the call only.
- A custom retry decision cannot be plugged in; you can turn retrying off with `max_retries=0` and decide yourself.
- The Django backend raises the same `PidgeyError`, see [Failures and timing](./django.md#failures-and-timing).

[← Back to the index](./README.md)
