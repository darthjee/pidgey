# Django Email Backend

**Minimum version:** `pidgey-client` `0.1.0` on Python 3.11 or later, with Django 5.2 or later.

`pidgey_client.django.EmailBackend` is a Django email backend, so `send_mail`, `EmailMessage.send()` and every other caller of Django's mail API send through Pidgey without a code change.
This page covers its configuration, what it refuses and how it fails.

## Prerequisites

| Requirement | Detail |
| --- | --- |
| Django 5.2 or later | On Python 3.11, Django 5.2: Django 6 needs Python 3.12. |
| An API token with scope `send` | See [Authentication](./authentication.md). The examples read it from the environment variable `PIDGEY_TOKEN` into the Django setting of the same name. |
| An active SMTP connection | Configured and activated for your organization in the admin UI. It decides the `From:` address of every message. |
| A reachable Pidgey over HTTPS | The examples use `https://pidgey.example.com`; replace it with your own host. |

## Installation

```bash
pip install "pidgey-client[django]"
```

The `django` extra adds `django>=5.2`. Without Django, importing `pidgey_client.django` raises `ImportError`; the rest of the library works.

## Quick Start

Name the backend in your settings:

```python
# settings.py
import os

EMAIL_BACKEND = "pidgey_client.django.EmailBackend"
PIDGEY_BASE_URL = "https://pidgey.example.com"
PIDGEY_TOKEN = os.environ["PIDGEY_TOKEN"]  # e.g. pdg_example...
DEFAULT_FROM_EMAIL = "no-reply@example.com"  # the address Pidgey sends from
```

Then send as usual, for example from `python manage.py shell`:

```python
from django.core.mail import send_mail

sent = send_mail("Hello", "Hi!", None, ["alice@example.com"])
print(sent)
```

Expected output:

```text
1
```

On Django 6.1 or later, a `MAILERS` entry can name the backend instead of `EMAIL_BACKEND`. Its `OPTIONS` are the [keyword overrides](#settings) of the backend:

```python
# settings.py
MAILERS = {
    "default": {
        "BACKEND": "pidgey_client.django.EmailBackend",
        "OPTIONS": {"timeout": 10},
    },
}
```

Django 6.1 deprecates `EMAIL_BACKEND`, `get_connection()` and the `connection` and `fail_silently` arguments of its mail functions in favour of `MAILERS` and `using=`. The backend works with both.

**Do not:** write the token in your settings file; read it from the environment or a secret store.

## Settings

The settings are read when the backend is built. Each one but the token also has a keyword argument of the backend, without the prefix and in lower case, which wins over the setting when it is not `None`: `get_connection(timeout=10)`, or `"OPTIONS": {"timeout": 10}` in a `MAILERS` entry.

| Setting | Keyword | Default |
| --- | --- | --- |
| `PIDGEY_BASE_URL` | `base_url` | required |
| `PIDGEY_TOKEN` | none | required |
| `PIDGEY_TIMEOUT` | `timeout` | `30.0` |
| `PIDGEY_TOTAL_TIMEOUT` | `total_timeout` | `None` |
| `PIDGEY_MAX_RETRIES` | `max_retries` | `2` |
| `PIDGEY_RETRY_DELAY` | `retry_delay` | `0.5` |
| `PIDGEY_RETRY_AMBIGUOUS` | `retry_ambiguous` | `False` |
| `PIDGEY_ALLOW_INSECURE_HTTP` | `allow_insecure_http` | `False` |

The meaning and the accepted values of each are those of the [options of the client](./sending.md#options). The other keyword arguments of the backend are `fail_silently` and [`integration`](#choosing-the-integration), which have no setting.

- `PIDGEY_TOKEN` is the only source of the token: there is no `token` keyword, and the backend does not read the environment.
- Django's `EMAIL_HOST`, `EMAIL_TIMEOUT` and the other SMTP settings are not read.
- A missing or invalid value raises `ImproperlyConfigured` when the backend is built, also with `fail_silently=True`.

**Do not:** build `base_url` (a keyword or an `OPTIONS` override) from untrusted input: `PIDGEY_TOKEN` is sent to whatever it resolves to.

## Shared client

Django builds a backend for every `send_mail`, so backends with the same options and token share one `PidgeyClient` per process, and connections are reused from one `send_mail` to the next. The process keeps the 8 most recently used clients. A changed token or option gives another client. The cache is safe across threads and `fork()`, and closing a backend closes nothing.

## Choosing the integration

The backend takes `integration`, the slug described in [choosing the integration](./sending.md#choosing-the-integration), as a keyword argument. It applies to every request of that backend, including each recipient of a message. It requires Pidgey 0.7.0 or later; older servers ignore it.

```python
from django.core.mail import get_connection, send_mail

billing = get_connection(integration="billing")
sent = send_mail("Invoice", "Hi!", None, ["alice@example.com"], connection=billing)
print(sent)
```

Expected output, with a token linked to an integration `billing`:

```text
1
```

On Django 6.1 or later, it can be an `OPTIONS` entry of a `MAILERS` alias, chosen with `using=`:

```python
# settings.py
MAILERS = {
    "default": {"BACKEND": "pidgey_client.django.EmailBackend"},
    "billing": {
        "BACKEND": "pidgey_client.django.EmailBackend",
        "OPTIONS": {"integration": "billing"},
    },
}
```

```python
from django.core.mail import send_mail

sent = send_mail("Invoice", "Hi!", None, ["alice@example.com"], using="billing")
print(sent)
```

Expected output:

```text
1
```

- There is no `PIDGEY_INTEGRATION` setting.
- `None` selects nothing. A value that is not a `str` raises `ImproperlyConfigured`, also with `fail_silently=True`.
- A slug that is not available to the token raises `UNKNOWN_INTEGRATION`. With `fail_silently=True` it is logged like any other failure; the slug is not logged.

**Do not:** build the slug from untrusted input: it chooses the sender.

## Switching from smtp.EmailBackend

| Topic | With this backend |
| --- | --- |
| `From:` | Set by Pidgey, from its SMTP connection. `from_email` is ignored without a warning, so set `DEFAULT_FROM_EMAIL` to the same address. |
| Display names | Dropped: `"Jane <jane@example.com>"` is sent to `jane@example.com`. |
| Addresses | Sent as written, or refused, never repaired, see [Refused messages](#refused-messages). |
| Several recipients | Separate copies. Each distinct address of `to`, `cc` and `bcc` gets its own request, its own `Message-ID` and a `To:` with only itself. There is no `Cc:` header, so recipients cannot reply to all or see the copies as one thread. |
| Attachments, `reply_to`, extra headers | Refused, never dropped. |
| IDN domains | Refused by the API (`VALIDATION_FAILED`): Pidgey does not convert them, while Django's SMTP backend does. |
| Exceptions | `PidgeyError`, not `smtplib.SMTPException`. |
| `auth_user`, `auth_password` | No meaning here: giving either one raises `TypeError`. |

## Refused messages

A message that Pidgey cannot carry raises `pidgey_client.django.UnsupportedMessageError`, a `ValueError`. The whole batch is checked first, so nothing is sent, and it is raised also with `fail_silently=True`. Its message names the field and the position of the message in the batch, never an address or the content.

| Refused | Detail |
| --- | --- |
| A recipient that is not a single address | Whitespace, comments or control characters inside the address, a list of addresses in one string, or a line break anywhere. So is an unquoted display name holding `,` `:` `;` `<` `>` `@` or a backslash: write `'"Doe, Jane" <jane@example.com>'`. |
| `attachments`, `reply_to`, `extra_headers` | Any of them, when not empty. |
| Alternatives | Anything other than the one `text/html` of a plain body, or the one `text/plain` of an HTML body. |
| `content_subtype` | Anything other than `plain` or `html`. |
| Bytes bodies | Bytes that are not UTF-8. |

```python
from django.core.mail import EmailMessage

from pidgey_client.django import UnsupportedMessageError

message = EmailMessage("Invoice", "Attached.", to=["alice@example.com"])
message.attach("invoice.txt", "1042", "text/plain")

try:
    message.send()
except UnsupportedMessageError as error:
    print(error)
```

Expected output:

```text
Message 0 of the batch: attachments is not supported.
```

`send_mail` with `html_message` is supported: the message carries both bodies.

## Failures and timing

`send_messages`, and so `send_mail` and `send_mass_mail`, returns the number of messages whose every recipient was sent. A message without recipients is not counted. The backend adds no retries to [those of the client](./errors.md#retries), and passes no idempotency key of yours, see [Idempotency in Django](./idempotency.md#the-django-backend).

| `fail_silently` | A failed request |
| --- | --- |
| `False` (default) | Raises its `PidgeyError`, and nothing else is attempted. |
| `True` | Is logged, and the other recipients and messages are still sent. |

**Delivery can be partial.** After an exception, the earlier recipients and messages were already sent, so sending the whole message again duplicates it for them.

On Django 6.1 with `MAILERS`, `fail_silently` can be an `OPTIONS` entry of an alias, since the argument of `send_mail` cannot be used with `using=`.

A message with *n* recipients makes *n* requests, one after the other. `PIDGEY_TOTAL_TIMEOUT` bounds each request, not the message or the batch, so the worst case is *n* times that bound. Without it, each request can take about [91.5 s](./sending.md#timeouts) with the defaults.

## Logging

With `fail_silently=True`, each failed request is logged as a `WARNING` of the `pidgey_client.django` logger, with `code`, `status_code`, `possibly_sent` and the positions of the message and of the recipient, and never an address, the subject, the body or the token. A `code` that is not 1 to 64 of `A-Z`, `0-9` and `_` is logged as `unrecognized`, since the server chooses it.

```python
import logging
import sys

from django.core.mail import get_connection, send_mail

logging.basicConfig(stream=sys.stdout, format="%(levelname)s %(name)s %(message)s")

connection = get_connection(fail_silently=True, integration="no-such-slug")
sent = send_mail("Invoice", "Hi!", None, ["alice@example.com"], connection=connection)
print(sent)
```

Expected output:

```text
WARNING pidgey_client.django Pidgey send failed: code=UNKNOWN_INTEGRATION status_code=422 possibly_sent=False message=0 recipient=0
0
```

## Quick reference

| Task | Setting or code |
| --- | --- |
| Use the backend | `EMAIL_BACKEND = "pidgey_client.django.EmailBackend"`, or a `MAILERS` entry |
| Where Pidgey is | `PIDGEY_BASE_URL` |
| The token | `PIDGEY_TOKEN` |
| Bound each request | `PIDGEY_TOTAL_TIMEOUT` |
| Choose the sender | `get_connection(integration="billing")`, or `OPTIONS` of a `MAILERS` alias |
| Swallow failures | `fail_silently=True`, logged by `pidgey_client.django` |

## Limitations

- No attachments, `reply_to`, extra headers or `From:` override.
- No shared `To:` or `Cc:` header: one copy per recipient.
- No idempotency key of the caller, and no per-message options: an option applies to a whole backend.
- The backend is synchronous: each `send_mail` waits for Pidgey.

[← Back to the index](./README.md)
