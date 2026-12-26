# pidgey-client

Python client library for the [Pidgey](https://github.com/darthjee/pidgey) email-delivery API.
It sends one email per call through `POST /v1/messages`, and has no runtime dependencies.
It also holds a [Django email backend](#django).

## Installation

Python 3.11 or later is required.

```bash
pip install pidgey-client
```

## Usage

```python
import os

from pidgey_client import PidgeyClient, PidgeyError

with PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"],  # e.g. pdg_example...
    base_url="https://pidgey.example.com",
) as client:
    try:
        result = client.send(
            to="user@example.com",
            subject="Hello",
            text="Hi!",
            html="<p>Hi!</p>",
        )
        # result: {"status": "sent", "smtp": {"code": 250, "message": "OK: queued as 1a2b3c"},
        #          "replayed": False}
    except PidgeyError as error:
        error.status_code  # e.g. 409
        error.code  # e.g. "NO_SMTP_CONNECTION"
        error.message  # from the API
        error.details  # validation details, or None
        error.smtp  # {"code": ..., "message": ...} when the SMTP server replied, or None
        error.possibly_sent  # True when the message may have been delivered

    client.send(to="user@example.com", subject="Hello", text="Hi!", idempotency_key="order-1234")
```

`send` takes keyword arguments only: `to`, `subject`, `text`, `html`, `integration` and
`idempotency_key`. An argument left as `None` is not sent. Each must be a `str`; every other rule
(address, subject length, at least one of `text` and `html`) is checked by the API.

The result is the success body of the API plus `replayed`, which is `True` when the server
answered with the stored result of an earlier request with the same idempotency key. Every call
carries an `Idempotency-Key`: yours (1 to 255 visible ASCII characters), or a new UUID.

`close()`, or leaving the `with` block, closes the kept connections. The client stays usable.

## Choosing the integration

`integration` names, by its slug, which of the token's linked integrations sends the message, and
so the sender:

```python
client.send(to="user@example.com", subject="Invoice", text="Attached below.", integration="billing")
```

- It requires Pidgey 0.7.0 or later. An older server ignores it, without an error, and sends
  through the token's usable integration with the lowest id; the client does not detect this.
- Without it, that same lowest-id integration sends.
- The value is sent as is, never trimmed or lowercased; the API alone validates it, so `""`
  answers `VALIDATION_FAILED`.
- A slug that is not available to the token raises `PidgeyError` with code `UNKNOWN_INTEGRATION`
  (422), with `possibly_sent=False`. It is never retried.
- Reusing an `idempotency_key` with another `integration`, or adding or removing it, raises
  `IDEMPOTENCY_KEY_REUSED`.
- It chooses who the email is from, so do not build it from untrusted input.

There is no option of the client and no environment variable for it. The Django backend takes it
as a [keyword argument](#choosing-the-integration-in-django).

## Options

Every option of `PidgeyClient` is a keyword argument.

| Option | Default | Meaning |
| --- | --- | --- |
| `token` | required | An API token with the `send` scope: at least 16 visible ASCII characters. Surrounding whitespace is stripped. |
| `base_url` | required | The `http` or `https` URL of Pidgey, in visible ASCII, without user, password, query or fragment. A path prefix is kept. |
| `allow_insecure_http` | `False` | Allows `http` to a host that is not the local machine. |
| `max_retries` | `2` | How many times `send` retries after the first attempt, as a non-negative `int`. `0` turns retries off. |
| `retry_delay` | `0.5` | Seconds, zero or more, waited before the first retry. The wait doubles each time, up to 8 s. |
| `retry_ambiguous` | `False` | Also retries failures that may have delivered the message ([Retries](#retries)). |
| `timeout` | `30.0` | Seconds allowed to one request, from the connection to the last byte of the answer. |
| `total_timeout` | `None` | Seconds allowed to the whole `send`; `None` for no other bound than `timeout`. |

## Errors

Every failure of `send`, and every bad option, raises `PidgeyError`. Branch on `code`, a plain
`str`:

| `code` | Meaning |
| --- | --- |
| `CLIENT_CONFIGURATION` | A bad option or argument. Nothing was sent. |
| `NETWORK_ERROR` | The connection failed or timed out. |
| `INVALID_RESPONSE` | The answer is not one of the Pidgey API (a redirect, a proxy page, a body over 64 KiB, ...). |
| any other | The error code of the API, such as `VALIDATION_FAILED`, `UNKNOWN_INTEGRATION` or `SMTP_REJECTED`. |

| Attribute | Content |
| --- | --- |
| `code`, `message` | What failed. `str(error)` is the message. |
| `possibly_sent` | Whether the message may have been delivered. |
| `status_code` | The HTTP status, or `None` when there was no answer. |
| `details`, `smtp` | Validation details and the SMTP reply, or `None`. |
| `body`, `body_truncated` | The start of the response text (at most 4 KiB), when one was read. |

`possibly_sent` is `False` when nothing can have reached the recipient, for example when the
connection could not be opened. When it is `True`, sending again may deliver the message twice.
Sending again with the same `idempotency_key` makes Pidgey answer with the stored result instead,
for as long as it keeps the key.

A `KeyboardInterrupt`, `SystemExit` or any other exception that is not an `Exception` propagates
as is. Delivery is then unknown.

## Retries

`send` retries, at most `max_retries` times, the failures that are safe to repeat. By default
these delivered nothing:

- a connection that could not be opened (`NETWORK_ERROR` with `possibly_sent=False`);
- `SMTP_CONNECTION_FAILED` and `SMTP_TEMPORARY_FAILURE`;
- an `SMTP_*` code this version does not know, on a `503`.

`retry_ambiguous=True` adds the transient failures that may have delivered the message
(`possibly_sent=True`): a connection that failed after the request was written, `SMTP_TIMEOUT`,
and an unknown `SMTP_*` code on a `504`. Turn it on only when an occasional duplicate is better
than a lost message.

Nothing else is retried, whatever the options: for example `VALIDATION_FAILED`, `SMTP_REJECTED`,
`SMTP_AUTH_FAILED`, `SMTP_PROTOCOL_ERROR`, `UNKNOWN_INTEGRATION`, `IDEMPOTENCY_KEY_IN_USE`, a
`500` or an `INVALID_RESPONSE`.

Every attempt of one `send` carries the same body and the same `Idempotency-Key`. When Pidgey
already holds the answer for that key, it replays it instead of sending again, and `replayed` is
`True`.

The wait before the n-th retry is `retry_delay * 2 ** (n - 1)` seconds, capped at 8, with no
jitter. When the retries stop, the last error is raised, with `possibly_sent=True` if any attempt
may have delivered the message.

### How long a `send` can take

With the defaults, a `send` can block for about 91.5 s: three attempts of 30 s each, plus waits of
0.5 s and 1 s. That is longer than the 30 s after which gunicorn kills a worker by default. Where
a request waits for the email, bound the whole call:

```python
client = PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"],
    base_url="https://pidgey.example.com",
    timeout=10,
    total_timeout=25,
)
```

No wait and no new attempt starts when `total_timeout` leaves no room for it; the last error is
then raised. Neither timeout bounds the name resolution
([Timeouts and connections](#timeouts-and-connections)).

## Security

- The token is not shown by `repr()`, is not part of any error, and is replaced by `[redacted]` in
  response texts. A client cannot be pickled or copied.
- An `http` URL sends the token in clear text, so it is refused for any host other than
  `localhost`, `127.0.0.0/8` and `::1` unless `allow_insecure_http=True`.
- TLS certificates are always verified. For a private certificate authority, set the
  `SSL_CERT_FILE` or `SSL_CERT_DIR` environment variable before creating the client.
- Redirects are not followed.
- Proxies are not supported: `HTTP_PROXY` and `HTTPS_PROXY` are ignored.
- The library logs nothing. The [Django backend](#django) logs the failed requests that
  `fail_silently` swallows.

## Timeouts and connections

`timeout` bounds one request as a whole, so a server answering a few bytes at a time cannot
stretch it. `total_timeout` shortens it when the time left for the call is smaller.

When a host resolves to several addresses, they are tried in turn within the same `timeout`. A
first address that never answers (often an IPv6 one) can use up all of it. The failure is then
`NETWORK_ERROR` with `possibly_sent=False`. The name resolution itself is not bounded by
`timeout`.

Connections are kept for reuse. One `PidgeyClient` can be shared across threads, and keeps
working after `fork()` (gunicorn `--preload`, multiprocessing, Celery).

## Django

`pidgey_client.django.EmailBackend` is a Django email backend, so `send_mail`,
`EmailMessage.send()` and every other caller of Django's mail API send through Pidgey without a
code change. It needs Django 5.2 or later, installed by the `django` extra:

```bash
pip install "pidgey-client[django]"
```

```python
# settings.py
import os

EMAIL_BACKEND = "pidgey_client.django.EmailBackend"
PIDGEY_BASE_URL = "https://pidgey.example.com"
PIDGEY_TOKEN = os.environ["PIDGEY_TOKEN"]  # e.g. pdg_example...
DEFAULT_FROM_EMAIL = "no-reply@example.com"  # the address Pidgey sends from
```

On Django 6.1 or later, a `MAILERS` entry can name the backend instead of `EMAIL_BACKEND`. Its
`OPTIONS` are the keyword overrides below:

```python
MAILERS = {
    "default": {
        "BACKEND": "pidgey_client.django.EmailBackend",
        "OPTIONS": {"timeout": 10},
    },
}
```

### Settings

The settings are read when the backend is built. Each one but the token also has a keyword
argument of the backend, without the prefix and in lower case, which wins over the setting when
it is not `None`: `get_connection(timeout=10)`. See [Options](#options) for their meaning.

| Setting | Default |
| --- | --- |
| `PIDGEY_BASE_URL` | required |
| `PIDGEY_TOKEN` | required |
| `PIDGEY_TIMEOUT` | `30.0` |
| `PIDGEY_TOTAL_TIMEOUT` | `None` |
| `PIDGEY_MAX_RETRIES` | `2` |
| `PIDGEY_RETRY_DELAY` | `0.5` |
| `PIDGEY_RETRY_AMBIGUOUS` | `False` |
| `PIDGEY_ALLOW_INSECURE_HTTP` | `False` |

- Backends with the same options and token share one `PidgeyClient` per process, so connections
  are reused from one `send_mail` to the next. The process keeps the 8 most recently used
  clients.
- `PIDGEY_TOKEN` is the only source of the token: there is no `token` keyword, and the backend
  does not read the environment.
- `PIDGEY_TOKEN` is sent to whatever `base_url` resolves to, including a keyword or `OPTIONS`
  override, so never build that value from untrusted input.
- Django's `EMAIL_HOST`, `EMAIL_TIMEOUT` and the other SMTP settings are not read.
- A missing or invalid value raises `ImproperlyConfigured`, also with `fail_silently=True`.

### Choosing the integration in Django

The backend takes `integration`, the slug described in
[Choosing the integration](#choosing-the-integration), as a keyword argument. It applies to every
request of that backend, including each recipient of a message. It requires Pidgey 0.7.0 or later;
older servers ignore it.

```python
from django.core.mail import get_connection, send_mail

billing = get_connection(integration="billing")
send_mail("Invoice", "Hi!", None, ["user@example.com"], connection=billing)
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

# anywhere
send_mail("Invoice", "Hi!", None, ["user@example.com"], using="billing")
```

- There is no `PIDGEY_INTEGRATION` setting.
- `None` selects nothing. A value that is not a `str` raises `ImproperlyConfigured`, also with
  `fail_silently=True`.
- With `fail_silently=True`, an `UNKNOWN_INTEGRATION` is logged like any other failure; the slug
  is not logged.
- The slug chooses the sender, so never build it from untrusted input.

### Switching from `smtp.EmailBackend`

- **`From:`** is set by Pidgey, from its SMTP connection. `from_email` is ignored without a
  warning, so set `DEFAULT_FROM_EMAIL` to the same address.
- **Display names are dropped:** `"Jane <jane@example.com>"` is sent to `jane@example.com`.
- **Addresses are sent as written, or refused**, never repaired. A recipient with whitespace,
  comments or control characters inside the address is refused, and so is an unquoted display
  name holding `,` `:` `;` `<` `>` `@` or a backslash: write `'"Doe, Jane" <jane@example.com>'`.
- **Several recipients become separate copies.** Each distinct address of `to`, `cc` and `bcc`
  gets its own request, its own `Message-ID` and a `To:` with only itself. There is no `Cc:`
  header, so recipients cannot reply to all or see the copies as one thread.
- **Attachments, `reply_to` and extra headers are refused**, never dropped. So are alternatives
  other than the one `text/html` of a plain body, or the one `text/plain` of an HTML body.
- **IDN domains are refused** (`VALIDATION_FAILED`): Pidgey does not convert them, while Django's
  SMTP backend does.
- **The exceptions are `PidgeyError`**, not `smtplib.SMTPException`.
- **`auth_user` and `auth_password`** of `send_mail` and `send_mass_mail` have no meaning here:
  giving either one raises `TypeError`.

A refused message, or a recipient that is not a single address, raises
`pidgey_client.django.UnsupportedMessageError`, a `ValueError`. The whole batch is checked first,
so nothing is sent, and it is raised also with `fail_silently=True`.

### Failures and timing

`send_messages` returns the number of messages whose every recipient was sent. The backend adds
no retries to [those of the client](#retries).

- With `fail_silently=False`, the first failed request raises its `PidgeyError` and nothing else
  is attempted. **Delivery can be partial:** the earlier recipients and messages were already
  sent, so sending the whole message again duplicates it for them.
- With `fail_silently=True`, the other recipients and messages are still sent. Each failed request
  is logged as a `WARNING` of the `pidgey_client.django` logger, with `code`, `status_code`,
  `possibly_sent` and the positions of the message and of the recipient, and never an address, the
  subject, the body or the token. A `code` that is not 1 to 64 of `A-Z`, `0-9` and `_` is logged
  as `unrecognized`, since the server chooses it.

A message with *n* recipients makes *n* requests, one after the other. `PIDGEY_TOTAL_TIMEOUT`
bounds each request, not the message or the batch, so the worst case is *n* times that bound.
