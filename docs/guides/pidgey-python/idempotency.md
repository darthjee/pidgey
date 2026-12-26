# Idempotency

**Minimum version:** `pidgey-client` `0.1.0` on Python 3.11 or later.

The library sends an idempotency key with every call, so that its own retries do not deliver a message twice.
This page covers the key you may give yourself and how to read a replayed answer.
How the server treats a key is described in [idempotency of the API guide](../pidgey-api/idempotency.md).

## Prerequisites

| Requirement | Detail |
| --- | --- |
| A working send | See [Sending a message](./sending.md#quick-start). |
| A Pidgey that honours `Idempotency-Key` | An older Pidgey ignores the header, so a retried attempt may deliver twice, see [Server compatibility](./limits-and-compatibility.md#server-compatibility). |
| The token in `os.environ["PIDGEY_TOKEN"]` | See [Authentication](./authentication.md). |

## Quick Start

Give two calls the same key to make them one send:

```python
import os

from pidgey_client import PidgeyClient

message = {
    "to": "alice@example.com",
    "subject": "Order 1042 confirmed",
    "text": "We received your order.",
}

with PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com"
) as client:
    first = client.send(**message, idempotency_key="order-1042-confirmation")
    second = client.send(**message, idempotency_key="order-1042-confirmation")

print(first["replayed"])
print(second["replayed"])
print(first["smtp"] == second["smtp"])
```

Expected output (the first run with this key):

```text
False
True
True
```

The second call sent nothing: it got the answer of the first one again.

## Which key is sent

| Case | Key sent |
| --- | --- |
| `client.send(..., idempotency_key=key)` | Yours. |
| `client.send(...)` | A new `uuid.uuid4()`, generated once per `send` call. |

Every attempt of one call reuses the same key and the same body. Two separate calls without a key of yours get two different keys, so they are two sends. To make a send safe to repeat from your own code, a queue or another process, derive the key from what you are sending, store it with the message and pass it every time.

**Do not:** build a new key when you repeat a send; a new key means a new message.

## The idempotency_key argument

Your key must be a `str` of 1 to 255 characters, each in the range `0x21` to `0x7E`: visible ASCII, without spaces. This is the syntax the server accepts. A key outside it raises `CLIENT_CONFIGURATION` before any request:

```python
import os

from pidgey_client import PidgeyClient, PidgeyError

with PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com"
) as client:
    try:
        client.send(
            to="alice@example.com", subject="Hello", text="Hi!", idempotency_key="order 1042"
        )
    except PidgeyError as error:
        print(error.code, error.possibly_sent)
        print(error.message)
```

Expected output:

```text
CLIENT_CONFIGURATION False
idempotency_key must be 1 to 255 visible ASCII characters
```

A key used again must come with the same message: another `to`, `subject`, `text`, `html` or `integration`, or adding or removing `integration`, raises `IDEMPOTENCY_KEY_REUSED`.

**Do not:** put personal data or a secret in a key.

## Replayed answers

A result with `replayed` set to `True` means: a stored answer was replayed, nothing was sent by this call. A result with `False` is the answer of a send made for this call.

How long a key is remembered, who shares it, what is stored and the answers `422` and `409` of a key used wrongly are rules of the server: see [the header](../pidgey-api/idempotency.md#the-idempotency-key-header) and [what is stored](../pidgey-api/idempotency.md#what-is-stored-and-what-releases-the-key) in the API guide. A stored failure comes back as a [`PidgeyError`](./errors.md), as the first answer did.

| Scenario | Option |
| --- | --- |
| One call, and you only want its own retries to be safe | Pass no key. |
| Your code may call `send` again for the same message | Pass your own `idempotency_key` and reuse it. |
| You changed the message | Use a new key. |

**Do not:** count a replayed result as a second delivery.

## The Django backend

The [Django backend](./django.md) accepts no key of yours. Each call of `send_mail` or `send_messages` sends a new key for each recipient, which protects its own retries only. **Sending the same Django message again can deliver it again**, for example when a task is run twice, or after a failure that left [delivery partial](./django.md#failures-and-timing).

Where a message must not be delivered twice, call [`PidgeyClient.send`](./sending.md) with your own `idempotency_key`.

**Do not:** retry a failed `send_mail` blindly when `possibly_sent` is `True`.

## Quick reference

| Item | Value |
| --- | --- |
| Argument | `client.send(..., idempotency_key=...)` |
| Default key | A UUID version 4, one per `send` call |
| Accepted syntax | 1 to 255 characters, `0x21` to `0x7E` |
| Retries of one call | Same key, same body |
| Replay marker | `result["replayed"]` |
| Django backend | No caller key |

## Limitations

- The library does not persist keys: a key that must survive a restart is yours to store.
- The library cannot tell whether a server honours the header.
- A key cannot turn an unknown delivery into a known one, see [the limit of the mechanism](../pidgey-api/idempotency.md#the-limit-of-the-mechanism).

[← Back to the index](./README.md)
