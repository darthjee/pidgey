# Sending A Message

**Minimum version:** `pidgey-client` `0.1.0` on Python 3.11 or later.

`send` is the single operation of the library: one call, one email to one recipient.
This page covers its arguments, every option of the client, the result, timeouts, connections and threads.
The rules of the request itself are in [sending a message in the API guide](../pidgey-api/sending-a-message.md).

## Prerequisites

| Requirement | Detail |
| --- | --- |
| An API token with scope `send` | See [Authentication](./authentication.md). The examples read it from `os.environ["PIDGEY_TOKEN"]`. |
| An active SMTP connection | Configured and activated for your organization in the admin UI. |
| A reachable Pidgey over HTTPS | The examples use `https://pidgey.example.com`; replace it with your own host. |

## Quick Start

```python
import os

from pidgey_client import PidgeyClient

with PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com"
) as client:
    result = client.send(
        to="alice@example.com",
        subject="Your order shipped",
        text="Your order #1042 is on its way.",
        html="<p>Your order <strong>#1042</strong> is on its way.</p>",
    )

print(result["status"], result["smtp"]["code"], result["replayed"])
```

Expected output:

```text
sent 250 False
```

## The send call

`client.send(...)` takes keyword arguments only. It blocks until the answer is in, and either returns the result or raises [`PidgeyError`](./errors.md).

| Argument | Required by the API | Content |
| --- | --- | --- |
| `to` | yes | The recipient. |
| `subject` | yes | The subject. |
| `text` | one of `text` or `html` | The plain-text body. An empty string counts as absent. |
| `html` | one of `text` or `html` | The HTML body. An empty string counts as absent. |
| `integration` | no | The slug of one of your token's integrations to send through, see [Choosing the integration](#choosing-the-integration). |
| `idempotency_key` | no | Your own key for this send, see [Idempotency](./idempotency.md). |

`to` and `subject` are required arguments of the method. An argument left as `None` is not sent, and any other value must be a `str`: that is all the library checks of a message, besides that it can be encoded as UTF-8. Every other rule (the address, the subject length, at least one of `text` and `html`) is checked by the API, and a refusal comes back as a `PidgeyError`. A value of a wrong type raises `CLIENT_CONFIGURATION` before any request. There is no other field: an argument such as `cc` is a `TypeError`.

The rules of the values and the size limits are in [sending a message in the API guide](../pidgey-api/sending-a-message.md#sending-one-message).

Without a body:

```python
import os

from pidgey_client import PidgeyClient, PidgeyError

with PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com"
) as client:
    try:
        client.send(to="alice@example.com", subject="Your order shipped", text="")
    except PidgeyError as error:
        print(error.status_code, error.code)
        print(error.details)
```

Expected output:

```text
400 VALIDATION_FAILED
['text or html is required']
```

## Choosing the integration

`integration` names, by its slug, which of the token's linked integrations sends the message, and so the sender:

```python
import os

from pidgey_client import PidgeyClient

with PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com"
) as client:
    result = client.send(
        to="alice@example.com", subject="Invoice", text="Attached below.", integration="billing"
    )

print(result["status"])
```

Expected output, with a token linked to an integration `billing`:

```text
sent
```

- It requires Pidgey 0.7.0 or later. An older server ignores it, without an error, and sends through the token's usable integration with the lowest id; the client does not detect this.
- Without it, that same lowest-id integration sends.
- The value is sent as is, never trimmed or lowercased; the API alone validates it, so `""` answers `VALIDATION_FAILED`.
- A slug that is not available to the token raises `PidgeyError` with code `UNKNOWN_INTEGRATION` (422), with `possibly_sent=False`. It is never retried.
- Reusing an `idempotency_key` with another `integration`, or adding or removing it, raises `IDEMPOTENCY_KEY_REUSED`.
- There is no option of the client and no environment variable for it: pass it to each `send`. The Django backend takes it as a [keyword argument](./django.md#choosing-the-integration).

The values it accepts and the answers it can get are in [choosing the integration of the API guide](../pidgey-api/sending-a-message.md#choosing-the-integration).

**Do not:** build `integration` from untrusted input: it chooses who the email is from.

## Options

Options are keyword arguments of `PidgeyClient(...)`. They are checked at once: an invalid one raises a `PidgeyError` with the code `CLIENT_CONFIGURATION` before any request.

| Option | Default | Rule |
| --- | --- | --- |
| `token` | required | At least 16 visible ASCII characters; surrounding whitespace is stripped. See [Authentication](./authentication.md#the-token-option). |
| `base_url` | required | The `http` or `https` URL of Pidgey, in visible ASCII, without user, password, query or fragment. A trailing slash is removed and a path prefix is kept: `https://pidgey.example.com/mail/` sends to `https://pidgey.example.com/mail/v1/messages`. |
| `allow_insecure_http` | `False` | A `bool`. Allows `http` to a host that is not the local machine, see [Cleartext transport](./authentication.md#cleartext-transport). |
| `max_retries` | `2` | A non-negative `int`: retries after the first attempt, so a call makes at most `max_retries + 1` attempts. `0` turns retries off. |
| `retry_delay` | `0.5` | Seconds, zero or more, waited before the first retry. The wait doubles each time, up to 8 s. See [Retries](./errors.md#retries). |
| `retry_ambiguous` | `False` | A `bool`: also retry the failures that may have delivered the message. See [Retries](./errors.md#retries). |
| `timeout` | `30.0` | Seconds, more than zero, allowed to one request, from the connection to the last byte of the answer. |
| `total_timeout` | `None` | Seconds, more than zero, allowed to the whole `send`; `None` for no other bound than `timeout`. |

A `bool` option takes `True` or `False` only, and a number option does not take a `bool`.

**Do not:** build a new client for every message.

**Do not:** build `base_url` from untrusted input: the token is sent to it.

## The result

On success `send` returns a `dict`: the body of the API as returned, plus `replayed`.

| Key | Content |
| --- | --- |
| `status` | `"sent"`. |
| `smtp` | `{"code": ..., "message": ...}`: the final reply of the SMTP server. Do not parse the message. |
| `replayed` | `True` when the server answered with the stored result of an earlier request with the same idempotency key, and nothing was sent by this call, see [Replayed answers](./idempotency.md#replayed-answers). |

The library does not require the fields of the body: a new one reaches you as it is.

A success means the SMTP server accepted the message, not that it reached the inbox.

**Do not:** fail on a key you do not know.

## Timeouts

`timeout` bounds **one request** as a whole, from the connection to the last byte of the answer, so a server answering a few bytes at a time cannot stretch it. `total_timeout` bounds the **whole call**, retries and waits included: it shortens `timeout` when the time left is smaller, and no wait and no new attempt starts when it leaves no room for it; the last error is then raised.

With the defaults, a `send` can block for about 91.5 s: three attempts of 30 s each, plus waits of 0.5 s and 1 s. That is longer than the 30 s after which gunicorn kills a worker by default. Where a request waits for the email, bound the whole call:

```python
import os

from pidgey_client import PidgeyClient

client = PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"],
    base_url="https://pidgey.example.com",
    timeout=10,
    total_timeout=25,
)

print(client.send(to="alice@example.com", subject="Hello", text="Hi!")["status"])
```

Expected output:

```text
sent
```

A request that runs out of time raises `NETWORK_ERROR`, with `possibly_sent=True` once the request was written.

Neither timeout bounds the **name resolution** of the host. When a host resolves to several addresses, they are tried in turn within the same `timeout`, and a first address that never answers (often an IPv6 one) can use up all of it. The failure is then `NETWORK_ERROR` with `possibly_sent=False`.

There is no way to cancel a running `send` from outside. A `KeyboardInterrupt`, `SystemExit` or any other exception that is not an `Exception` propagates as is, and delivery is then unknown.

**Do not:** use a timeout of a few seconds in production; the request waits for the SMTP server, and cutting a slow send short leaves its delivery unknown.

## Connections

Connections are kept and reused. Close them with `close()`, or use the client as a context manager: leaving the `with` block calls `close()`. The client stays usable afterwards, and the next `send` opens a new connection.

```python
import os

from pidgey_client import PidgeyClient

client = PidgeyClient(token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com")
try:
    print(client.send(to="alice@example.com", subject="First", text="Hi!")["status"])
finally:
    client.close()

print(client.send(to="alice@example.com", subject="Second", text="Hi!")["status"])
client.close()
```

Expected output:

```text
sent
sent
```

## Threads and fork

One `PidgeyClient` can be shared across threads, and keeps working after `fork()` (gunicorn `--preload`, multiprocessing, Celery): the child opens its own connections.

It cannot be pickled or copied, so do not pass it as an argument to another process or to a task.

## Quick reference

| Task | Code or option |
| --- | --- |
| Send | `client.send(to=..., subject=..., text=..., html=...)` |
| Choose the sender | `client.send(..., integration="billing")` |
| Use your own key | `client.send(..., idempotency_key="order-1042")` |
| Bound one request | `timeout` |
| Bound the whole call | `total_timeout` |
| Close the connections | `client.close()` or a `with` block |
| Detect a replay | `result["replayed"]` |

## Limitations

- One recipient per call. No `cc`, `bcc`, `from` override, attachments or templates; see [limits of the API](../pidgey-api/limits-and-compatibility.md#features-that-are-not-in-v1).
- The library is synchronous: there is no `asyncio` client and no way to cancel a call.
- There is no option to replace the HTTP transport, and proxies are not supported.
- There is no way to query a message after it was sent.

[← Back to the index](./README.md)
