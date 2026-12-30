# Python client: Django email backend

`pidgey_client.django.EmailBackend`, an optional `BaseEmailBackend` subclass shipped with
[`pidgey-client`](python.md), built on the [library](python-library.md). `send_mail`,
`EmailMessage.send()` and every other caller of Django's mail API go through it, so a project
switches to Pidgey by changing settings only.

## Packaging and versions

- **Extra `django`:** `pip install "pidgey-client[django]"` declares `django>=5.2`, a floor only.
- **Path:** `EMAIL_BACKEND = "pidgey_client.django.EmailBackend"`.
- **Lazy Django:** `pidgey_client` never imports Django. Importing `pidgey_client.django` without
  Django raises `ImportError` with the install hint.
- **Supported Django:** 5.2 LTS and later; supported means tested (5.2 on Python 3.11, the newest
  locked Django on newer Pythons).
- **Django 6.1 `MAILERS`:** `EMAIL_BACKEND`, `get_connection()` and `fail_silently=` are
  deprecated there but still work and stay the documented path. A `MAILERS` entry can name the
  backend as `BACKEND`, with the keyword overrides as `OPTIONS`.

Rejected: building on django-anymail (runtime dependencies) and a separate
`pidgey-client-django` distribution.

## Settings

Flat `PIDGEY_*` settings, read when the backend is constructed; an absent one falls back to the
library's default.

| Setting | Default | [Library option](python-library.md#constructor) |
| --- | --- | --- |
| `PIDGEY_BASE_URL` | required | `base_url` |
| `PIDGEY_TOKEN` | required | `token` |
| `PIDGEY_TIMEOUT` | `30.0` | `timeout` |
| `PIDGEY_TOTAL_TIMEOUT` | `None` | `total_timeout` |
| `PIDGEY_MAX_RETRIES` | `2` | `max_retries` |
| `PIDGEY_RETRY_DELAY` | `0.5` | `retry_delay` |
| `PIDGEY_RETRY_AMBIGUOUS` | `False` | `retry_ambiguous` |
| `PIDGEY_ALLOW_INSECURE_HTTP` | `False` | `allow_insecure_http` |

- **Keyword overrides** (`get_connection(timeout=10, ...)`), one per option except the token. One
  wins only when it is not `None`, so an override cannot set `total_timeout` back to `None`.
- **The token has one source, `PIDGEY_TOKEN`.** There is no `token` keyword and no `**kwargs`:
  Django's `get_connection` frame would keep a `token=` argument visible in debug reports. The
  backend does not read the environment; the project's settings module does.
- `PIDGEY_BASE_URL` and `PIDGEY_TOKEN` count as missing when absent, `None` or `""`. Any other
  setting present is passed to the library, `None` included (valid for `total_timeout`, refused
  for `timeout`).
- A missing or invalid setting raises `ImproperlyConfigured` when the backend is built (the
  library's `CLIENT_CONFIGURATION` is chained), **even with `fail_silently=True`**, and never
  includes the token or the URL.
- Django's `EMAIL_*` settings are not read.
- Besides the overrides, the constructor takes `username` and `password` (only `None`, which
  Django 5.2's `send_mail` always passes; a value is a `TypeError`), and `alias` and
  `_ignore_unknown_kwargs` (what Django 6.1 passes for a `MAILERS` entry). It sets
  `self.fail_silently` itself.

## Message mapping

Each Django message becomes **one `send` per recipient**, with only the v1 fields (plus the
[integration selector](#integration-selector-of-the-backend)).

| Django feature | Behaviour |
| --- | --- |
| `to`, `cc`, `bcc` | **Fan-out:** one request per distinct recipient, in that order. Duplicates are dropped, comparing the local part exactly and an ASCII domain case-insensitively. Each copy is addressed to its own recipient: no shared `To:`, no `Cc:`, its own `Message-ID`. |
| Address forms (`jane@example.com`, `Jane <jane@example.com>`, a `(name, address)` tuple) | The bare address is sent, as a literal slice of what was written; the name is dropped. Anything that is not exactly one address is refused (below). |
| IDN domain | Passed as is, and the API refuses it (`VALIDATION_FAILED`), unlike Django's SMTP backend. |
| `from_email` | **Ignored**, no warning. `From:` is the SMTP connection's `fromAddress`. |
| `subject` | `str(subject)`; the API validates it. |
| `bytes`, `bytearray`, `memoryview` content | Decoded as UTF-8; invalid UTF-8 is refused. |
| `content_subtype` `plain` / `html` | The body is `text` / `html`, with at most one alternative of the other type (parameters and case of the MIME type ignored). |
| Any other subtype or alternative | **Refused.** |
| Empty body | Sent as `""`, which the API treats as not sent. |
| `attachments`, `reply_to`, `extra_headers` | **Refused** when non-empty: dropping them would lose content silently. |
| `encoding` | Ignored. |

- **Address rule.** Refused: CR or LF anywhere, a list, tuple or bytes part. Otherwise the string
  must be `local@domain` or `Name <local@domain>`, optionally with surrounding spaces or tabs and
  one trailing comment. Comma lists, group syntax, a bare `jane` and whitespace or a comment
  inside the address are refused. `email.utils` was rejected: it silently rewrites addresses and
  behaves differently across patch releases.
- **Refusal** raises `UnsupportedMessageError` (a `ValueError`), naming the field and the
  message's index, never an address or content. The whole batch is checked **before any
  request**, a message without recipients included, and it is raised **even with
  `fail_silently=True`**: it is a call-site bug.
- Refusing now and accepting later is not a breaking change; the reverse would be.

## Sending

- `send_messages` returns the number of **messages** whose every recipient succeeded. An empty or
  `None` list returns `0`; a message without recipients is not sent and not counted.
- Each request has the library's own `Idempotency-Key` and [retry policy](python-library.md#retries);
  the backend adds none.
- `fail_silently=False`: the first failure raises its `PidgeyError` unchanged and nothing after it
  is attempted, so earlier recipients may already have the message.
- `fail_silently=True`: the failure is logged, and the remaining recipients and messages are
  still sent.
- A message with *n* recipients makes *n* sequential requests, and `PIDGEY_TOTAL_TIMEOUT` bounds
  each request, not the batch.

**Logging.** Logger `pidgey_client.django`, one `WARNING` per failed request with `code`,
`status_code`, `possibly_sent`, and the 0-based indexes of the message and of the recipient (its
position after deduplication). A `code` not matching `[A-Z0-9_]{1,64}` is logged as
`unrecognized`. Never an address, the subject, the body, the token, the error message or a
traceback. Successes are not logged.

**Differences from Django's SMTP backend** for a project switching over: `From:` comes from
Pidgey's connection; display names are dropped; several recipients get separate copies;
attachments, `reply_to` and extra headers are refused; errors are `PidgeyError`, not
`smtplib.SMTPException`.

## Integration selector of the backend

`EmailBackend` takes `integration` as a keyword argument only:
`get_connection(integration="billing")`, passed as `connection=`, or the `OPTIONS` of a `MAILERS`
entry on Django 6.1.

- There is **no `PIDGEY_INTEGRATION` setting**, and no per-message selector.
- It is passed to every `send` of the backend instance, every recipient of the fan-out included.
  `None` sends no field.
- A value that is not a `str` raises `ImproperlyConfigured` when the backend is built, even with
  `fail_silently=True`.
- It is an argument of each `send`, not a client option, so it is not part of the
  [cache key](#shared-client): backends that differ only by selector share one client and its
  connections.
- With `fail_silently=True`, an `UNKNOWN_INTEGRATION` failure is logged like any other. The slug
  is not logged.
- The [minimum server version](python-library.md#integration-selector) is that of the library.

## Shared client

Django builds a backend per `send_mail`, so a client per backend would pay a new connection for
every email. Instead, backends that resolve the same options and token share one `PidgeyClient`
per process, and its connections are reused across `send_mail` calls and backend instances.
`send_messages` does not close them, `open()` returns `False` and `close()` does nothing.

**Cache.** An LRU of 8 clients, in `django/_cache.py`:

- A backend finds or builds its client when it is constructed. A hit becomes the most recently
  used entry.
- A missing client is built outside the lock and then added only if its key is still absent. When
  another thread added one meanwhile, that one is used and the redundant client is closed.
- Adding a ninth entry evicts the least recently used one and closes its client. A backend that
  still holds it can go on sending, since a closed client stays usable.
- Evicted and redundant clients are closed outside the lock, so closing a socket never stalls
  other threads.
- A refused configuration never creates an entry: each later backend raises
  `ImproperlyConfigured` again. An unhashable option value is a miss, then refused the same way.
- Fork safety: in a new process (another PID) the cache is replaced, lock included, before any
  lock is taken. The inherited clients are dropped without `close()`, so the parent's connections
  are left alone and a lock held at the fork cannot deadlock the child.

**Key.** Every resolved option as a `(type, value)` pair, in a fixed order, then a digest of the
token. An absent setting has its own marker.

- The type is there because `True`, `1` and `1.0` are equal in Python: with bare values, a value
  the constructor refuses could find the client of an accepted one.
- The digest is `HMAC-SHA-256(salt, token)`, with a random salt per process. It keeps the raw
  token out of the keys; it is not a secrecy control.
- The token digested is the stripped one held in the library's `_Secret` wrapper, which is what
  `token_digest` takes, so a padded and an unpadded form of a token share a client.
- `token_digest` never raises. A value that is not a `str` is held, and digested, as `""`; a token
  with a surrogate, which UTF-8 cannot encode, is digested with `surrogatepass`. Both then reach
  the constructor, which refuses them, so the error is `ImproperlyConfigured` and no error report
  quotes part of the token.

**Equivalent options are not normalised**, on purpose. An absent setting and the same default
written out, `5` and `5.0`, or `base_url` with and without a trailing slash give separate
entries. Each client is correct for its options, so the only cost is a slot of the cache.

## Token hygiene

- `_client_for`, in `django/_settings.py`, is the only reader of `settings.PIDGEY_TOKEN`. It reads
  it once per call, straight into a `_Secret`, so the value checked, digested and sent is the
  same one.
- No local variable of `_client_for` names the raw token, so its frame does not show it even with
  `DEBUG=True`. It is also decorated with bare `@sensitive_variables()`, so with `DEBUG` off
  Django's error reports hide all of its local variables.
- The `PIDGEY_TOKEN` setting itself is cleansed by Django's `SafeExceptionReporterFilter`, by its
  name, with no configuration.
- Neither the backend nor a cache key holds the raw token. The cached clients hold it, each in
  its `_Secret` wrapper, and `token_digest` reads it without binding it to a name. `repr(backend)`
  shows no option values.

## Tests

In `clients/python/tests/unit/django/`, with Django configured once by its `conftest.py`, with an
example `SECRET_KEY` (Django's safe-settings report refuses an empty one). An autouse fixture
there gives each test an empty client cache. The `MAILERS` test is skipped below Django 6.1, and
the test that really forks runs on POSIX only. The lazy import is tested in
`tests/unit/test_django_import.py`, which needs no configured Django.

They drive the real `send_mail`, `EmailMessage.send()` and `get_connection()` against the local
test server, with no Django project. The "without Django" cases are in the
[build smoke check](python.md#build-smoke-check).
