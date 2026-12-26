# Python Client: Django Email Backend (spec)

Part of the [Python client spec](../python-client.md). An optional Django email backend built
on the library of [library.md](library.md), so a Django project sends its email through Pidgey
without changing its code. First consumer: Majora's Django backend, which sends email with
`django.core.mail.send_mail`.

**Status:** built (#351) and described in [clients/python.md](../../clients/python.md), including
the process-wide [shared client cache](#security-and-performance), `@sensitive_variables` and the
debug-report hygiene, with their [test cases](#testing) (#363). The "without Django" check of an
installed wheel is built (#353), as part of the
[build smoke check](testing.md#build-smoke-check).

## Decided

- **A Django email backend**: a subclass of
  `django.core.mail.backends.base.BaseEmailBackend`, so `send_mail`, `EmailMessage.send()` and
  every other caller of Django's mail API go through it.
- **Shipped with the library as an optional extra.** It lives in the same distribution as the
  library; installing the extra pulls Django support in, a plain install does not
  ([packaging.md](packaging.md#dependencies)). It is the only extra the distribution declares,
  and its version range has a floor only ([packaging.md](packaging.md#extras)).
- **Extra `django`, module `pidgey_client.django`, Django 5.2 or later:**
  `pip install "pidgey-client[django]"` declares `django>=5.2`, and a project sets
  `EMAIL_BACKEND = "pidgey_client.django.EmailBackend"`
  ([Packaging and versions](#packaging-and-versions)).
- **Django is imported only by the backend's module.** The core client never imports Django, so
  it works without Django installed and without Django settings
  ([library.md](library.md#decided)).
- **Settings only.** A Django project switches to Pidgey by changing its settings
  (`EMAIL_BACKEND`, or a [`MAILERS` entry](#packaging-and-versions) on Django 6.1, and the
  backend's own settings); no code change. Wiring it into Majora happens in Majora's repository,
  not in this epic.
- **v1 fields only.** The backend sends through the library, so each request carries only `to`
  (one address), `subject`, `text` and `html`, plus the `integration` selector when the backend
  was built with one ([library.md](library.md#decided)); the `From:` header is set by the server. A Django message
  can carry more (several recipients, `cc`/`bcc`, a `from_email`, `reply_to`, extra headers,
  attachments); the backend fans recipients out and refuses what it cannot carry
  ([Message mapping](#message-mapping)).
- **Strict now, loosen later.** Refusing a message feature today and accepting it later is not a
  breaking change. Silently dropping a feature today and refusing it later is.

## Backend

Django's contract for a backend: `send_messages(email_messages)` returns the number of messages
sent, and with `fail_silently=True` it must not raise on a send failure.

The client's options are in [library.md](library.md#surface). The backend exposes each of them
as a setting, including `total_timeout`, which bounds a whole `send`, for example under a web
worker's timeout ([library.md](library.md#timeouts-and-redirects)).

Checked against the first consumer: Majora pins Django 5.2 on Python 3.11, and its only mail
call is a plain-text `send_mail(subject, message, from_email=DEFAULT_FROM_EMAIL,
recipient_list=[user.email])`, so it has one recipient, no HTML, no attachments and no
`reply_to`.

**Scope:** this section owns the extra's name, the module path, the non-secret settings, the
message mapping, the `send_messages` / `fail_silently` / partial-failure semantics, the Django
versions, the backend's required test cases, and logging. Not owned here:

- the token setting (the only token source), keeping it out of debug and error reports, and the
  shared client (and so what `open()` / `close()` keep) are decided by #283
  ([Security and performance](#security-and-performance));
- the test framework is decided ([testing.md](testing.md#django-test-setup)), and so are the CI
  jobs (#281, [testing.md](testing.md#ci)); this section only lists the backend's required cases
  and the Django matrix constraint ([Testing](#testing)).

### Packaging and versions

**Decision:**

- **Extra:** `django`, so `pip install "pidgey-client[django]"`. It declares `django>=5.2`: a
  floor only, no cap ([packaging.md](packaging.md#version-ranges)).
- **Module and class:** `pidgey_client.django.EmailBackend`, so
  `EMAIL_BACKEND = "pidgey_client.django.EmailBackend"`. This mirrors Django's own
  `django.core.mail.backends.smtp.EmailBackend` naming. Absolute imports make the submodule name
  `django` safe.
- **Lazy Django:** `pidgey_client/__init__.py` never imports `pidgey_client.django`. Importing
  `pidgey_client.django` without Django installed raises `ImportError` with the hint
  ``install "pidgey-client[django]"``, chained from the original error.
- **Supported Django:** 5.2 LTS and later. 5.2 is the only line that runs on the Python 3.11
  floor ([packaging.md](packaging.md#python-versions)); 4.2 LTS is end of life (April 2026).
  Supported means what CI tests: 5.2 on the Python floor, and the newest stable Django on the
  newest Python ([Testing](#testing)).
- **Django 6.1 and `MAILERS`:** Django 6.1 deprecates `EMAIL_BACKEND`, `get_connection()`,
  `fail_silently=` and `connection=` in favour of the `MAILERS` setting (removal in Django 2028).
  They still work, so they stay the documented path, which also covers 5.2. A `MAILERS` entry can
  name the backend as its `BACKEND`, with the [keyword overrides](#settings) as its `OPTIONS`; a
  `token` there is a `TypeError`, as everywhere. Django 6.1 no longer sets `fail_silently` on a
  backend subclass, so the backend sets it itself.

**Rejected:**

- **Building on django-anymail:** it adds runtime dependencies (`requests`, Anymail), against the
  zero-dependency rule, and a third-party project for one backend.
- **A separate `pidgey-client-django` distribution:** already rejected by the one-distribution
  decision ([packaging.md](packaging.md#extras)).

### Settings

**Decision:**

- **Flat `PIDGEY_*` settings**, read from `django.conf.settings` when the backend is
  constructed. A setting that is absent falls back to the library's own default, so the backend
  behaves like a plain `PidgeyClient`.

  | Setting | Default | Library option |
  | --- | --- | --- |
  | `PIDGEY_BASE_URL` | required | `base_url` |
  | `PIDGEY_TOKEN` | required | `token` |
  | `PIDGEY_TIMEOUT` | `30.0` | `timeout` |
  | `PIDGEY_TOTAL_TIMEOUT` | `None` | `total_timeout` |
  | `PIDGEY_MAX_RETRIES` | `2` | `max_retries` |
  | `PIDGEY_RETRY_DELAY` | `0.5` | `retry_delay` |
  | `PIDGEY_RETRY_AMBIGUOUS` | `False` | `retry_ambiguous` |
  | `PIDGEY_ALLOW_INSECURE_HTTP` | `False` | `allow_insecure_http` |

- **Keyword overrides:** `EmailBackend(fail_silently=False, *, base_url=None, timeout=None, ...)`.
  A keyword argument given to `get_connection(...)` overrides the setting when it is not `None`,
  as Django's SMTP backend does with `host` and `timeout`. So an override cannot set
  `total_timeout` back to `None`. **There is no `token` keyword and no `**kwargs`**:
  `PIDGEY_TOKEN` is the only source of the token, and `get_connection(token=...)` is Python's own
  `TypeError` ([Security and performance](#security-and-performance)).
- **Integration selector** (#315): `EmailBackend(..., integration=None)`, a keyword argument with
  **no setting** (no `PIDGEY_INTEGRATION`). Why it is exposed: the token has no keyword override,
  so without it a Django project could reach only one sender.
  - It is passed to every `send` of the instance, every recipient of the fan-out included;
    `None` sends no field.
  - A value that is not a `str` raises `ImproperlyConfigured` when the backend is built, even
    with `fail_silently=True`.
  - It is not a client option, so it is not part of the client cache key
    ([Security and performance](#security-and-performance)).
  - It requires Pidgey 0.7.0 or later ([library.md](library.md#surface)).
- **What Django passes on its own** is also accepted by the constructor:
  - `username` and `password`, only as `None`, which `send_mail` and `send_mass_mail` of Django
    5.2 always pass. A value (`auth_user`, `auth_password`) is a `TypeError`, not naming it: the
    backend has no use for SMTP credentials and does not drop them silently.
  - `alias` and `_ignore_unknown_kwargs`, which a `MAILERS` entry of Django 6.1 passes.
- **Django's `EMAIL_*` settings are not read.** `EMAIL_TIMEOUT` does not mean the same thing as
  `timeout`, and `EMAIL_HOST` and the other SMTP settings have no counterpart.
- **Configuration errors:**
  - `PIDGEY_BASE_URL` and `PIDGEY_TOKEN` count as missing when absent, `None` or `""`. Any other
    setting that is present is passed to the library, `None` included (valid for
    `PIDGEY_TOTAL_TIMEOUT`, invalid for `PIDGEY_TIMEOUT`).
  - A missing `PIDGEY_BASE_URL` or token raises `django.core.exceptions.ImproperlyConfigured`
    when the backend is constructed.
  - The library's `CLIENT_CONFIGURATION` for an invalid value (a bad URL, a wrong type) is
    re-raised as `ImproperlyConfigured`, chained
    ([errors-and-retry.md](errors-and-retry.md#error-class-and-codes)).
  - These errors are raised **even with `fail_silently=True`**: that flag covers send failures,
    not deployment bugs. The message never includes the token or the URL.

**Rejected:**

- **A `PIDGEY = {...}` dict setting (Anymail style):** Django's own mail settings are flat, and
  flat names map one-to-one onto environment variables.
- **Reusing `EMAIL_TIMEOUT` and the other `EMAIL_*` settings:** different meaning, and it couples
  the backend to SMTP settings it does not use.
- **Swallowing configuration errors under `fail_silently=True`:** it would hide deployment bugs
  in exactly the projects that turned errors off.

### Message mapping

**Decision:** each Django message becomes **one `send` per recipient**, with only the v1 fields
(plus the backend's [integration selector](#settings), which no message feature sets).

| Django feature | Behaviour |
| --- | --- |
| `to`, `cc`, `bcc` (`message.recipients()`) | **Fan-out:** one request per distinct recipient, in order: `to`, then `cc`, then `bcc`. Duplicates are dropped, comparing the bare address with the **local part exact and the domain case-insensitive**: local parts are case-sensitive (RFC 5321 §2.4), and a duplicate is better than dropping a real mailbox. Only an ASCII domain is compared case-insensitively: lowercasing maps the Kelvin sign to `k`, which is another domain. Each copy is addressed to its own recipient, so `To:` lists only that recipient and no `Cc:` header exists, and each gets its own `Message-ID`: recipients cannot reply-all or see the copies as one thread (the README says so). Bcc privacy is preserved by construction. |
| Address forms (`"jane@example.com"`, `"Jane <jane@example.com>"`, a `(name, address)` tuple as Django's `sanitize_address` accepts) | The bare address is sent and the name is dropped (v1 has no display names). The address sent is always a literal slice of what was written, never a rewritten one; a recipient that is not exactly one address is refused ([address rule](#message-mapping), below). The API stays the validator for the rest: ASCII-only, dots and further syntax. |
| IDN domain (`jane@exämple.com`) | Passed as is, and the API refuses it (`VALIDATION_FAILED`), since Pidgey never converts a domain. Django's SMTP backend punycode-encodes such domains, so an address that works over SMTP fails here; the README says so. |
| `from_email` | **Ignored, no warning.** Django always sets it (`DEFAULT_FROM_EMAIL` at worst), so refusing it would refuse every message. `From:` is the SMTP connection's `fromAddress`, which also keeps SPF, DKIM and DMARC aligned; the README says to set `DEFAULT_FROM_EMAIL` to the same value. |
| `subject` | `str(subject)`, so lazy translation strings work. Length, newlines and control characters are left to the API (`400 VALIDATION_FAILED`). |
| `body` or alternative content as `bytes`, `bytearray` or `memoryview` | Decoded as UTF-8, the encoding of the request. Bytes that are not UTF-8 are **refused**. |
| `body` with `content_subtype == "plain"` | `text`. Its alternatives may hold **at most one** `text/html` alternative, which becomes `html` (`EmailMultiAlternatives`, `send_mail(html_message=...)`). |
| `body` with `content_subtype == "html"` | `html`. Its alternatives may hold **at most one** `text/plain` alternative, which becomes `text`. |
| Any other `content_subtype` | **Refused.** |
| Other alternatives | Refused: a second alternative, one whose type matches the body's (`text/html` with an html body, `text/plain` with a plain body), or any other MIME type. An alternative's type is compared case-insensitively, ignoring parameters (`text/html; charset=utf-8` is `text/html`). In Django 5.2+ alternatives are `EmailAlternative(content, mimetype)` named tuples, which unpack as `(content, mimetype)`. |
| Empty body | Sent as `""`, which the API treats as not sent; for example, an empty plain body with an html alternative sends html only. |
| `attachments` | **Refused** when non-empty. Dropping them would lose content silently. |
| `reply_to` | **Refused** when non-empty. Dropping it would send replies elsewhere silently. |
| `extra_headers` | **Refused** when non-empty. This includes `Reply-To`, `Message-ID` and `List-Unsubscribe` given as headers. Nothing else is lost: Django adds `Date` and `Message-ID` only in `message()`, which this backend never calls. |
| `encoding` | Ignored: the request is JSON in UTF-8, and the server picks the MIME encoding. |

- **Address rule** (it applies to a string recipient and to the address of a `(name, address)`
  tuple; lazy strings and `Address` objects are converted with `str()`):
  - Refused: CR or LF in any part (address or name), and a part that is a list, a tuple, `bytes`
    or `bytearray`.
  - Otherwise the whole string must be `ADDRESS`, optionally preceded by spaces or tabs, or
    `NAME <ADDRESS>`. Each is followed only by spaces or tabs and at most one comment.
  - `ADDRESS` is `local@domain`. `local` is a quoted string (no control characters; a backslash
    escapes printable ASCII) or one or more characters other than ASCII controls, space, DEL and
    `" ( ) , : ; < > @ [ \ ]`. `domain` is the same unquoted run, or a `[...]` literal with no
    ASCII control, space, DEL, `[`, `\` or `]`.
  - `NAME` is dropped and may be empty. It holds quoted strings and any other characters except
    `" \ , : ; < > @`, so `J. Doe <jane@example.com>` is accepted and
    `Doe, Jane <jane@example.com>` is refused.
  - The comment holds no parentheses or backslash.
  - So group syntax, comma lists, a bare `jane`, and whitespace or a comment inside an address are
    refused. `a b@example.com` is refused by the backend, without reaching the API.
- **Refusal:**
  - It raises `pidgey_client.django.UnsupportedMessageError`, a `ValueError` subclass. It names
    the field and the message's index in the batch, never an address or the content.
  - The whole batch is checked **before any request**, so a batch holding one refused message
    sends nothing. A message without recipients is checked like any other.
  - It is raised **even with `fail_silently=True`**: it is a call-site bug, as the library treats
    an unknown keyword argument (a `TypeError`), and as Django's SMTP backend raises address
    errors regardless of `fail_silently`.

**Rejected:**

- **Refuse several recipients:** breaks `send_mail(recipient_list=[a, b])`, the most common
  multi-recipient call.
- **Send to the first recipient only:** silent loss of the other recipients.
- **Refuse `cc` but fan out `to` / `bcc`:** fan-out already loses the shared `To:` header for
  several `to`s too. One rule is easier to document than a split one.
- **Ignore attachments, `reply_to` or headers with a `warnings.warn` / log line:** a warning in
  production logs is easy to miss, and it silently loses content. Tightening it later would be a
  breaking change.
- **Refuse `from_email`:** Django always sets it.
- **`email.utils.getaddresses([value])` with an exactly-one check** (the first decision, dropped
  at implementation): it silently rewrites addresses (`a@x.com .evil.org` becomes
  `a@x.com.evil.org`, `a(c)b@x.com` becomes `ab@x.com`, a tab in `a@x.com<TAB>b` joins the two),
  raises `RecursionError` on crafted input, behaves differently across patch releases, and
  accepts group syntax such as `friends: a@x.com;`.
- **`email.utils.parseaddr`:** it parses the same way, and its result for comma lists differs
  across Python versions (CVE-2023-27043 fix).
- **Case-insensitive deduplication of the whole address:** local parts are case-sensitive, so it
  could drop a real mailbox.
- **Punycode-encoding IDN domains in the backend:** the server never converts domains, and v1 is
  ASCII-only by decision ([email/message-scope.md](../../email/message-scope.md)).
- **Swallowing refusals under `fail_silently=True`:** it would hide call-site bugs in exactly the
  projects that turned errors off.

### Sending

**Decision:**

- `send_messages(email_messages)` returns the number of **messages** for which every recipient's
  request succeeded (not the number of requests). An empty or `None` list returns `0` and sends
  nothing. A message with no recipients sends nothing and is not counted, as in Django's SMTP
  backend.
- Each request uses the library's default `Idempotency-Key` (a new UUID per `send`) and its retry
  policy ([errors-and-retry.md](errors-and-retry.md#retry-policy-and-idempotency-key)). The
  backend adds no retries of its own.
- **`fail_silently=False`:** the first failed request raises its `PidgeyError` unchanged, with
  `possibly_sent` and the other fields as the library sets them. Nothing after it is attempted
  (neither the remaining recipients nor the remaining messages), as Django's SMTP backend stops
  at the first exception. Earlier recipients may already have received the message; the README
  states this partial delivery.
- **`fail_silently=True`:** a failed request is logged
  ([Security and performance](#security-and-performance)). The backend goes on with the
  message's remaining recipients and the remaining messages, so as much is delivered as possible.
  A message with any failed recipient is not counted. `possibly_sent` is not surfaced, beyond the
  log.
- `open()`, `close()` and the context manager follow `BaseEmailBackend`. The backend uses a
  process-wide shared client, so `open()` returns `False` and `close()` does not close its
  connections ([Security and performance](#security-and-performance)).

**Edge cases:**

- Empty or `None` list: returns `0`. A message with no recipients: not sent, not counted.
  An empty-string recipient is dropped by Django's `message.recipients()`.
- No `text` and no `html` (both empty): left to the API, `400 VALIDATION_FAILED`, a send failure
  like any other.
- A body over 1 MiB: `413 HTTP_413`, raised per request (the same for every recipient, so the
  first failure stops the batch unless `fail_silently`).
- Duplicate recipients across `to` / `cc` / `bcc`: sent once (local part exact, ASCII domain
  case-insensitive); `Jane@example.com` and `jane@example.com` are two recipients.
- A recipient that the [address rule](#message-mapping) does not accept (CR/LF, a comma list,
  group syntax, no `@`): the message is refused before any request.
- Lazy strings in the subject, body or addresses: converted with `str()`.
- A non-ASCII or IDN address: passed as is; the API refuses it (`VALIDATION_FAILED`), unlike
  Django's SMTP backend.
- `connection=` reuse (`with get_connection() as conn: ...`) works: `open()` and `close()` leave
  the shared client's connections alone, which stay pooled for later `send_messages` calls.

**Rejected:**

- **A stable `Idempotency-Key` derived from the message:** Django has no stable message id
  before building the MIME message, and the library's per-`send` key already makes its own
  retries safe.

### Testing

**Decision:** the required cases, run as decided in [testing.md](testing.md) (framework, server
style, Django setup; the CI jobs are decided by #281 in [testing.md](testing.md#ci)):

- **With Django:**
  - Django is a development dependency. The tests use `settings.configure()` (no Django project)
    and drive the real `send_mail`, `EmailMessage.send()` and `get_connection()` against the same
    real local server as the library tests.
  - Cases:
    - every row of the mapping table, including each address form and refusal, an html body with
      a text alternative, and an alternative type with parameters;
    - the fan-out order and deduplication;
    - each refusal, including that the batch is checked before any request;
    - the return count, with full success, a partial failure and an empty list;
    - `fail_silently` both ways, including that the failed request is logged without an address;
    - `ImproperlyConfigured` for a missing or invalid setting, also with `fail_silently=True`;
    - each setting and its keyword override; `get_connection(token=...)` is a `TypeError`;
    - a missing `PIDGEY_TOKEN` raises `ImproperlyConfigured`;
    - `PIDGEY_TOKEN` is cleansed by `SafeExceptionReporterFilter`, and a debug report of an
      `ImproperlyConfigured` raised for an invalid setting (built with
      `get_traceback_frame_variables`) shows no frame variable holding the token;
    - two `send_mail` calls with the same settings share one client (one TCP connection), and
      `override_settings` yields a different client, including when only
      `PIDGEY_ALLOW_INSECURE_HTTP` changes;
    - the client cache is bounded at 8 entries: a ninth distinct configuration evicts the least
      recently used client, which is closed, and a recently used one survives;
    - after `os.fork()` (POSIX only) with the cache lock held by another thread, the child's
      `send_mail` completes (no deadlock).
- **Without Django:** the build smoke check ([testing.md](testing.md#build-smoke-check),
  [packaging.md](packaging.md#constraints-handed-on))
  installs the wheel **without** the extra in a clean environment, imports `pidgey_client`,
  asserts `"django" not in sys.modules`, and asserts that `import pidgey_client.django` raises
  the `ImportError` with the install hint.
- The cases about `PIDGEY_TOKEN` cleansing, the debug report, the shared client, the cache bound
  and the fork are built (#363).
- **Django matrix** (constraint for #281): the backend tests run with Django 5.2 on the Python
  floor (3.11) and with the newest stable Django on the newest Python. It is met by splitting
  Django by Python version in the development group
  ([testing.md](testing.md#django-per-python-version)).

### Compatibility

**Decision:**

- A new, optional extra: no change for the core library or for Pidgey (no backend change).
- For a project switching from `smtp.EmailBackend` (Majora), the README lists what differs:
  - `From:` comes from Pidgey's SMTP connection, not `from_email`.
  - Display names are dropped.
  - Several recipients become separate copies, so there are no `Cc:` headers.
  - Attachments, `reply_to` and extra headers are refused.
  - The exceptions are `PidgeyError`, not `smtplib.SMTPException`. Majora's `except Exception`
    still catches them.
- Majora's current use (one recipient, plain text) is unaffected by any refusal.
- **When the API gains a field** (the pending items of
  [email/message-scope.md](../../email/message-scope.md)), the backend maps it natively instead
  of fanning out or refusing. For example, native `cc` makes copies show the other recipients, a
  visible change. The versioning rules (decided by #282,
  [packaging.md > Releases](packaging.md#versioning-and-breaking-changes)) apply to that release.

## Security and performance

The library's own rules (token handling, connection reuse, body caps, thread-safety) are owned by
[library.md](library.md#performance-and-security). The point specific to Django is where the
token lives: in the project's settings, which Django shows in its debug and error reports unless
the setting's name is filtered.

**Decision:**

- **Logging:**
  - Logger `pidgey_client.django`. Each failed request is logged at `WARNING`, with the error's
    `code`, `status_code`, `possibly_sent`, the message's index in the batch and the recipient's
    index within it (both 0-based; the recipient's is its position after deduplication).
  - The `code` is the server's text, so it is logged only when it matches `[A-Z0-9_]{1,64}`, and
    as `unrecognized` otherwise: no server can put a forged line or an address in the log. The
    error's message and traceback are not logged, as they may quote the message.
  - **Never** an address, the subject, the body or the token. Recipients are personal data, and
    Django projects often ship logs to third parties.
  - Successful sends are not logged (the caller logs, as Majora does).
- **Fan-out cost:** a message with *n* recipients makes *n* sequential requests.
  `PIDGEY_TOTAL_TIMEOUT` bounds each request, not the batch, so the worst case is *n* × that
  bound. The README states it. A batch-wide deadline is not added in v1 (transactional mail, few
  recipients).
- **`From:` spoofing:** none possible through the backend, since `from_email` is ignored and the
  server sets `From:`.

- **Token source (decided by #283):**
  - **`PIDGEY_TOKEN`**, required, completes the flat `PIDGEY_*` table.
  - **No environment fallback inside the backend.** The project's settings module reads the
    environment (`PIDGEY_TOKEN = os.environ["PIDGEY_TOKEN"]`), as Django projects do for every
    secret; the README shows it.
  - **No keyword override of the token.** Django's `get_connection(backend, fail_silently,
    **kwds)` keeps `kwds` in its own frame, which `@sensitive_variables` on the backend cannot
    reach, so a `token=` keyword would sit in a frame that Django's debug page and Sentry capture.
    The other overrides carry no secret and stay. A call with `token=` is Python's own
    `TypeError` (naming the keyword, not the value).
- **Debug and error reports:**
  - Django's `SafeExceptionReporterFilter` hides every setting whose name matches
    `API|TOKEN|KEY|SECRET|PASS|SIGNATURE`, so `PIDGEY_TOKEN` is masked in the debug page and in
    the admin error mails with no extra configuration. A test pins it
    (`get_safe_settings()["PIDGEY_TOKEN"]` is the cleansed substitute).
  - The one place the backend reads `settings.PIDGEY_TOKEN` is a single helper (it resolves the
    options and builds or finds the client), decorated with bare `@sensitive_variables()`, which
    hides **all** of that frame's locals in Django's reports. Every other frame holds only the
    library's `_Secret` wrapper ([library.md](library.md#token-secrecy)). A test builds a debug
    report for an `ImproperlyConfigured` raised there.
  - The backend never stores the raw token, and `repr(backend)` shows no option values.
- **Client reuse:**
  - Django builds a **new backend per `send_mail`** (`get_connection()` each time), so a client
    per backend instance would pay a TCP + TLS handshake per email.
  - The backend uses a **process-wide cache of clients keyed by every resolved option**: base
    URL, a keyed digest of the token (below), `timeout`, `total_timeout`, `max_retries`,
    `retry_delay`, `retry_ambiguous` **and `allow_insecure_http`**. A client built with one
    value of any option is never served to a backend resolving another (notably, an
    `allow_insecure_http=True` client must not serve a backend that did not ask for it). Backend
    instances with the same configuration share one `PidgeyClient`, whose pool is thread-safe and
    fork-safe ([library.md](library.md#connection-reuse-and-thread-safety)). A configuration
    change (for example `override_settings` in tests) resolves to a different key and a new
    client.
  - **The cache is bounded: an LRU of 8 entries.** A lookup moves its entry to the most recent
    end; adding a ninth evicts the least recently used one and `close()`s its client, so rotating
    settings (tests, a token rotated in a long-running process) cannot grow the cache or leak
    connections. Closing a client another thread is using is safe: its in-use connections are
    closed when returned and the client stays usable
    ([library.md](library.md#connection-reuse-and-thread-safety)).
  - **The token digest** is `HMAC-SHA-256(salt, token)`, with a random per-process salt
    (`secrets.token_bytes(32)` at import). It is **not a secrecy control** (the settings and the
    process memory hold the token anyway): it only keeps the raw token out of the dict keys, so a
    dump or `repr` of the cache, or a debugger inspecting it, does not show it, and the salt
    keeps the value from being compared across processes or looked up in a table.
  - **Fork safety.** The cache's state (its lock, its entries and the PID it was built in) is one
    object. The PID is checked **before** the lock is taken; in a different PID the state is
    replaced by a fresh one (a **new `threading.Lock`** and an empty cache) by a single
    assignment, and the inherited clients are dropped without `close()`, so a lock held by
    another parent thread at `fork()` cannot deadlock the child and the parent's sockets stay
    untouched (the same rule as the client's pool,
    [library.md](library.md#connection-reuse-and-thread-safety)).
  - `open()` returns `False` and `close()` does nothing to the shared client: connections outlive
    a single `send_messages`, which is the point. Idle connections are capped by the pool (10).

**Rejected:**

- **Reading `os.environ` in the backend:** two sources of truth, hidden from `diffsettings`.
- **A `PIDGEY_TOKEN_FILE` setting:** no consumer; it can be added later.
- **A custom `DEFAULT_EXCEPTION_REPORTER_FILTER`:** projects own that setting.
- **One client per backend instance, or per `send_messages`:** no reuse between `send_mail`
  calls.
- **A single global client ignoring the options:** it breaks `override_settings` and per-call
  overrides.
- **Keeping `get_connection(token=...)`, decorated `@sensitive_variables("token", "kwargs")`:**
  Django's own `get_connection` frame (`kwds`) is outside the backend's reach, so the token would
  stay visible in debug reports; no consumer needs it, since Majora and other projects set the
  token in settings.
- **An unbounded client cache:** it grows with every distinct configuration seen.
- **A plain SHA-256 digest of the token in the key:** unsalted, it is comparable across processes
  and tables; the keyed digest costs the same.
