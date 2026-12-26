# Using The Pidgey Python Client

**Minimum version:** `pidgey-client` `0.1.0` on Python 3.11 or later.

`pidgey-client` is the official Python library for sending email through a Pidgey.
This guide is for anyone calling a Pidgey from Python or Django code.
It covers installing the package, authenticating, sending a message, the Django email backend, idempotency keys, reading failures and the compatibility you can count on.

## Table of Contents

- [Authentication](./authentication.md): how the library takes the token and protects it.
- [Sending a message](./sending.md): the `send` call, every option, the result, timeouts, connections and threads.
- [Django email backend](./django.md): sending Django's mail through Pidgey.
- [Idempotency](./idempotency.md): how a call avoids delivering the same message twice.
- [Errors](./errors.md): every field of `PidgeyError`, the client-local codes and what is retried.
- [Limits and compatibility](./limits-and-compatibility.md): versioning, supported servers, Python and Django, and what may change.

## Prerequisites

| Requirement | Detail |
| --- | --- |
| A reachable Pidgey | Served over HTTPS. This guide uses `https://pidgey.example.com`; replace it with your own host. |
| An API token with scope `send` | See [how to obtain one](../pidgey-api/authentication.md). The examples read it from the environment variable `PIDGEY_TOKEN`. |
| An active SMTP connection | Configured and activated for your organization in the admin UI. It decides the `From:` address of every message. |
| Python 3.11 or later | With `pip`, or any tool that installs from PyPI. |
| Django 5.2 or later | Only for the [Django email backend](./django.md). |

## Installation

Install the library, which has no runtime dependencies:

```bash
pip install pidgey-client
```

For the Django email backend, install the `django` extra, which adds Django:

```bash
pip install "pidgey-client[django]"
```

## Quick Start

You need a token already; [authentication of the API guide](../pidgey-api/authentication.md) explains how to get one.
Save this as `send.py`, with your own host and recipient, and run `python send.py`:

```python
import os

from pidgey_client import PidgeyClient

with PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com"
) as client:
    result = client.send(to="alice@example.com", subject="Hello", text="Hi!")

print(result)
```

Expected output, where the text after `queued as` is the answer of your SMTP server:

```text
{'status': 'sent', 'smtp': {'code': 250, 'message': '2.0.0 Ok: queued as 6MvEW4tgldfqX9rvBhEOnU'}, 'replayed': False}
```

**Do not:** write the token in your source code; read it from the environment or a secret store.

## Quick reference

Every option of `PidgeyClient` is a keyword argument.

| Name | Purpose | Described in |
| --- | --- | --- |
| `token` | The API token the client sends. | [Authentication](./authentication.md#the-token-option) |
| `base_url` | The address of your Pidgey. | [Sending a message](./sending.md#options) |
| `allow_insecure_http` | Opt-in for cleartext transport. | [Authentication](./authentication.md#cleartext-transport) |
| `timeout` | The time limit of an attempt, in seconds. | [Sending a message](./sending.md#timeouts) |
| `total_timeout` | The time limit of a whole `send`, in seconds. | [Sending a message](./sending.md#timeouts) |
| `max_retries` | The number of retries. | [Errors](./errors.md#retries) |
| `retry_delay` | The pace of the retries, in seconds. | [Errors](./errors.md#retries) |
| `retry_ambiguous` | Retrying failures of unknown delivery. | [Errors](./errors.md#retries) |

The public names of the package:

| Name | Purpose | Described in |
| --- | --- | --- |
| `pidgey_client.PidgeyClient` | The client class. | [Sending a message](./sending.md) |
| `pidgey_client.PidgeyError` | The class of every failure. | [Errors](./errors.md#the-pidgeyerror-fields) |
| `pidgey_client.__version__` | The version of the library, as a string. | [Limits and compatibility](./limits-and-compatibility.md#versioning) |
| `pidgey_client.django.EmailBackend` | The Django email backend. | [Django email backend](./django.md) |
| `pidgey_client.django.UnsupportedMessageError` | A message the backend refuses to send. | [Django email backend](./django.md#refused-messages) |

Each request is identified by `User-Agent: pidgey-client-python/<version>`. There is no option to add the name of your application to it.

## Typing

The package ships `py.typed`, so a type checker reads its annotations without a stub package. The keyword arguments of `send` and of `PidgeyClient` are annotated, the result of `send` is a typed dictionary (`status`, `smtp` and `replayed`), and so is `PidgeyError.smtp`. The class of the result is not one of the public names: let your type checker infer it.

## Limitations

- Python 3.11 or later is required.
- The library sends email through `/v1` and does nothing else; see [Limits and compatibility](./limits-and-compatibility.md).
- The library is synchronous: there is no `asyncio` client.
- Proxies are not supported.
- The library logs nothing. Only the Django backend logs, when `fail_silently` swallows a failure.

| Scenario | Option |
| --- | --- |
| You want to send a first message | Follow [Quick Start](#quick-start). |
| You use `send_mail` in a Django project | Read [Django email backend](./django.md). |
| The constructor raises `CLIENT_CONFIGURATION` for an `http://` address | Read [Cleartext transport](./authentication.md#cleartext-transport). |
| A send failed and you wonder whether to try again | Read [Errors](./errors.md#retries). |
| You must bound the total time of a call | Read [Timeouts](./sending.md#timeouts). |
| You are about to upgrade the library | Read [Limits and compatibility](./limits-and-compatibility.md). |
