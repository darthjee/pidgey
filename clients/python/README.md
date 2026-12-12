# pidgey-client

Python client library for the [Pidgey](https://github.com/darthjee/pidgey) email-delivery API.
It sends one email per call through `POST /v1/messages`, and has no runtime dependencies.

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

`send` takes keyword arguments only: `to`, `subject`, `text`, `html` and `idempotency_key`. An
argument left as `None` is not sent. Each must be a `str`; every other rule (address, subject
length, at least one of `text` and `html`) is checked by the API.

The result is the success body of the API plus `replayed`, which is `True` when the server
answered with the stored result of an earlier request with the same idempotency key. Every call
carries an `Idempotency-Key`: yours (1 to 255 visible ASCII characters), or a new UUID.

`close()`, or leaving the `with` block, closes the kept connections. The client stays usable.

## Options

Every option of `PidgeyClient` is a keyword argument.

| Option | Default | Meaning |
| --- | --- | --- |
| `token` | required | An API token with the `send` scope: at least 16 visible ASCII characters. Surrounding whitespace is stripped. |
| `base_url` | required | The `http` or `https` URL of Pidgey, in visible ASCII, without user, password, query or fragment. A path prefix is kept. |
| `allow_insecure_http` | `False` | Allows `http` to a host that is not the local machine. |
| `max_retries` | `2` | A non-negative `int`. |
| `retry_delay` | `0.5` | Seconds, zero or more. |
| `retry_ambiguous` | `False` | A `bool`. |
| `timeout` | `30.0` | Seconds allowed to one request, from the connection to the last byte of the answer. |
| `total_timeout` | `None` | Seconds allowed to the whole `send`; `None` for no other bound than `timeout`. |

`max_retries`, `retry_delay` and `retry_ambiguous` are validated but have no effect yet: this
version makes one request per `send`.

## Errors

Every failure of `send`, and every bad option, raises `PidgeyError`. Branch on `code`, a plain
`str`:

| `code` | Meaning |
| --- | --- |
| `CLIENT_CONFIGURATION` | A bad option or argument. Nothing was sent. |
| `NETWORK_ERROR` | The connection failed or timed out. |
| `INVALID_RESPONSE` | The answer is not one of the Pidgey API (a redirect, a proxy page, a body over 64 KiB, ...). |
| any other | The error code of the API, such as `VALIDATION_FAILED` or `SMTP_REJECTED`. |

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

## Security

- The token is not shown by `repr()`, is not part of any error, and is replaced by `[redacted]` in
  response texts. A client cannot be pickled or copied.
- An `http` URL sends the token in clear text, so it is refused for any host other than
  `localhost`, `127.0.0.0/8` and `::1` unless `allow_insecure_http=True`.
- TLS certificates are always verified. For a private certificate authority, set the
  `SSL_CERT_FILE` or `SSL_CERT_DIR` environment variable before creating the client.
- Redirects are not followed.
- Proxies are not supported: `HTTP_PROXY` and `HTTPS_PROXY` are ignored.
- The library logs nothing.

## Timeouts and connections

`timeout` bounds one request as a whole, so a server answering a few bytes at a time cannot
stretch it. `total_timeout` shortens it when the time left for the call is smaller.

When a host resolves to several addresses, they are tried in turn within the same `timeout`. A
first address that never answers (often an IPv6 one) can use up all of it. The failure is then
`NETWORK_ERROR` with `possibly_sent=False`. The name resolution itself is not bounded by
`timeout`.

Connections are kept for reuse. One `PidgeyClient` can be shared across threads, and keeps
working after `fork()` (gunicorn `--preload`, multiprocessing, Celery).
