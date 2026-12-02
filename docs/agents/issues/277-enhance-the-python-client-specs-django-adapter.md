## Description

Enhancement sub-issue of epic #271: decide **the Django adapter** for the Python client and record the decision in its specs.

- Parent epic: #271 ("Create and publish a Python client for Pidgey").
- Depends on: the *Write the Python client specs* sub-issue of #271.
- Docs only: edits the spec files under `docs/agents/specs/python-client/` and replaces only this sub-issue's **Pending decision** markers in the hub `docs/agents/specs/python-client.md`. No code, CI or agent change.
- Owner: `product-owner`, consulting `email` for the message mapping.

## Problem

Epic #271 puts an optional Django email backend in scope: a `django.core.mail.backends.base.BaseEmailBackend` subclass, so a Django project (Majora first) switches to Pidgey with settings only (`EMAIL_BACKEND`, plus the service URL and API token) and keeps `send_mail`, its templates and logging. Pidgey's `POST /v1/messages` only accepts one `to`, `subject`, `text` and `html`; the server sets `From:`. Django messages can carry several recipients, `cc`/`bcc`, a custom `from_email`, `reply_to`, extra headers and attachments.

## Expected Behavior

- The specs state how the backend ships (optional extra, e.g. `pip install <pkg>[django]`; module path; Django imported lazily so the core client never needs Django).
- The specs state the settings it reads and their defaults.
- The specs state, for each Django message feature the v1 API cannot carry, what happens: one request per recipient, an error, ignored with a warning, etc. — and what `send_messages` returns and raises, including `fail_silently` semantics and partial failures.
- The specs state the supported Django versions and how the backend is tested (with and without Django installed).
- The hub `docs/agents/specs/python-client.md` no longer lists a pending decision for this topic.
- Rejected alternatives are recorded with the reason (as `docs/agents/clients.md` does for the Node client).

## Solution

Fill `docs/agents/specs/python-client/django.md` with the decisions below, with each rejected alternative and its reason, and replace #277's row and markers in the hub `docs/agents/specs/python-client.md`, and the #277 pointers in `packaging.md` (Extras, constraints handed on) and `testing.md`. The `email` advisor has reviewed the recipient and header mapping, and its corrections are included below. Checked against the first consumer: Majora pins Django 5.2 on Python 3.11, and its only mail call is a plain-text `send_mail(subject, message, from_email=DEFAULT_FROM_EMAIL, recipient_list=[user.email])`, so it has one recipient, no HTML, no attachments and no `reply_to`.

Guiding rule: **strict now, loosen later.** Refusing a message feature today and accepting it later is not a breaking change. Silently dropping a feature today and refusing it later is.

### Scope boundaries

- #277 owns: the extra's name, the module path, the non-secret settings, the message mapping, the `send_messages` / `fail_silently` / partial-failure semantics, the Django versions, the backend's required test cases, and logging.
- #283 owns, unchanged: the token setting's name and its environment fallback, keeping it out of debug and error reports, and whether one `PidgeyClient` is reused across `send_messages` calls (and so what `open()` / `close()` keep). `django.md` links to #283 for these and does not repeat them.
- #279 / #281 own the test framework and the CI jobs. #277 only hands them the backend's required cases and the Django matrix constraint.

### Packaging

- **Extra:** `django`, so `pip install "pidgey-client[django]"`. It declares `django>=5.2`: a floor only, no cap ([packaging.md > Version ranges](docs/agents/specs/python-client/packaging.md)).
- **Module and class:** `pidgey_client.django.EmailBackend`, so `EMAIL_BACKEND = "pidgey_client.django.EmailBackend"`. This mirrors Django's own `django.core.mail.backends.smtp.EmailBackend` naming. Absolute imports make the submodule name `django` safe.
- **Lazy Django:** `pidgey_client/__init__.py` never imports `pidgey_client.django`. Importing `pidgey_client.django` without Django installed raises `ImportError` with the hint ``install "pidgey-client[django]"``, chained from the original error.
- **Supported Django:** 5.2 LTS and later. 5.2 is the only line that runs on the Python 3.11 floor; 4.2 LTS is end of life (April 2026). Supported means what CI tests: 5.2 on the Python floor, and the newest stable Django on the newest Python ([Testing strategy](#testing-strategy)).

### Settings and defaults

- **Flat `PIDGEY_*` settings**, read from `django.conf.settings` when the backend is constructed. A setting that is absent falls back to the library's own default, so the backend behaves like a plain `PidgeyClient`.

  | Setting | Default | Library option |
  | --- | --- | --- |
  | `PIDGEY_BASE_URL` | required | `base_url` |
  | token setting | required, named by #283 | `token` |
  | `PIDGEY_TIMEOUT` | `30.0` | `timeout` |
  | `PIDGEY_TOTAL_TIMEOUT` | `None` | `total_timeout` |
  | `PIDGEY_MAX_RETRIES` | `2` | `max_retries` |
  | `PIDGEY_RETRY_DELAY` | `0.5` | `retry_delay` |
  | `PIDGEY_RETRY_AMBIGUOUS` | `False` | `retry_ambiguous` |
  | `PIDGEY_ALLOW_INSECURE_HTTP` | `False` | `allow_insecure_http` |

- **Keyword overrides:** `EmailBackend(fail_silently=False, *, base_url=None, timeout=None, ...)`. A keyword argument given to `get_connection(...)` overrides the setting, as Django's SMTP backend does with `host` and `timeout`. The token override is #283's.
- **Django's `EMAIL_*` settings are not read.** `EMAIL_TIMEOUT` does not mean the same thing as `timeout`, and `EMAIL_HOST` and the other SMTP settings have no counterpart.
- **Configuration errors:**
  - A missing `PIDGEY_BASE_URL` or token raises `django.core.exceptions.ImproperlyConfigured` when the backend is constructed.
  - The library's `CLIENT_CONFIGURATION` for an invalid value (a bad URL, a wrong type) is re-raised as `ImproperlyConfigured`, chained.
  - These errors are raised **even with `fail_silently=True`**: that flag covers send failures, not deployment bugs. The message never includes the token or the URL.

### Message mapping

Each Django message becomes **one `send` per recipient**, with only the v1 fields.

| Django feature | Behaviour |
| --- | --- |
| `to`, `cc`, `bcc` (`message.recipients()`) | **Fan-out:** one request per distinct recipient, in order: `to`, then `cc`, then `bcc`. Duplicates are dropped, comparing the bare address with the **local part exact and the domain case-insensitive**: local parts are case-sensitive (RFC 5321 §2.4), and a duplicate is better than dropping a real mailbox. Each copy is addressed to its own recipient, so `To:` lists only that recipient and no `Cc:` header exists, and each gets its own `Message-ID`: recipients cannot reply-all or see the copies as one thread (the README says so). Bcc privacy is preserved by construction. |
| Address forms (`"jane@example.com"`, `"Jane <jane@example.com>"`, a `(name, address)` tuple as Django's `sanitize_address` accepts) | The bare address is sent and the name is dropped (v1 has no display names). An address containing CR or LF is refused **before** parsing (Django's `sanitize_address` raises on newlines, and parsing can hide them). A string is parsed with `email.utils.getaddresses([value])`, not `parseaddr`, whose result for `"a@x, b@y"` differs across Python versions since the CVE-2023-27043 fix. It must yield exactly one address that is non-empty and contains `@`, otherwise the message is refused (this covers group syntax, comma lists and a bare `"jane"`). The API stays the validator for everything else: ASCII-only and syntax. |
| IDN domain (`jane@exämple.com`) | Passed as is, and the API refuses it (`VALIDATION_FAILED`), since Pidgey never converts a domain. Django's SMTP backend punycode-encodes such domains, so an address that works over SMTP fails here; the README says so. |
| `from_email` | **Ignored, no warning.** Django always sets it (`DEFAULT_FROM_EMAIL` at worst), so refusing it would refuse every message. `From:` is the SMTP connection's `fromAddress`, which also keeps SPF, DKIM and DMARC aligned; the README says to set `DEFAULT_FROM_EMAIL` to the same value. |
| `subject` | `str(subject)`, so lazy translation strings work. Length, newlines and control characters are left to the API (`400 VALIDATION_FAILED`). |
| `body` with `content_subtype == "plain"` | `text`. Its alternatives may hold **at most one** `text/html` alternative, which becomes `html` (`EmailMultiAlternatives`, `send_mail(html_message=...)`). |
| `body` with `content_subtype == "html"` | `html`. Its alternatives may hold **at most one** `text/plain` alternative, which becomes `text`. |
| Any other `content_subtype` | **Refused.** |
| Other alternatives | Refused: a second alternative, one whose type matches the body's (`text/html` with an html body, `text/plain` with a plain body), or any other MIME type. An alternative's type is compared case-insensitively, ignoring parameters (`text/html; charset=utf-8` is `text/html`). In Django 5.2+ alternatives are `EmailAlternative(content, mimetype)` named tuples, which unpack as `(content, mimetype)`. |
| Empty body | Sent as `""`, which the API treats as not sent; for example, an empty plain body with an html alternative sends html only. |
| `attachments` | **Refused** when non-empty. Dropping them would lose content silently. |
| `reply_to` | **Refused** when non-empty. Dropping it would send replies elsewhere silently. |
| `extra_headers` | **Refused** when non-empty. This includes `Reply-To`, `Message-ID` and `List-Unsubscribe` given as headers. Nothing else is lost: Django adds `Date` and `Message-ID` only in `message()`, which this backend never calls. |
| `encoding` | Ignored: the request is JSON in UTF-8, and the server picks the MIME encoding. |

- **Refusal:**
  - It raises `pidgey_client.django.UnsupportedMessageError`, a `ValueError` subclass. It names the field and the message's index in the batch, never an address or the content.
  - The whole batch is checked **before any request**, so a batch holding one refused message sends nothing.
  - It is raised **even with `fail_silently=True`**: it is a call-site bug, as the library treats an unknown keyword argument (a `TypeError`), and as Django's SMTP backend raises address errors regardless of `fail_silently`.
- **When the API gains a field** (message-scope.md's pending items), the backend maps it natively instead of fanning out or refusing. For example, native `cc` makes copies show the other recipients, a visible change. #282's versioning rules apply to that release.

### Send semantics

- `send_messages(email_messages)` returns the number of **messages** for which every recipient's request succeeded (not the number of requests). An empty or `None` list returns `0` and sends nothing. A message with no recipients is skipped and not counted, as in Django's SMTP backend.
- Each request uses the library's default `Idempotency-Key` (a new UUID per `send`) and its retry policy. The backend adds no retries of its own.
- **`fail_silently=False`:** the first failed request raises its `PidgeyError` unchanged, with `possibly_sent` and the other fields as the library sets them. Nothing after it is attempted (neither the remaining recipients nor the remaining messages), as Django's SMTP backend stops at the first exception. Earlier recipients may already have received the message; the README states this partial delivery.
- **`fail_silently=True`:** a failed request is logged ([Performance and security](#performance-and-security)). The backend goes on with the message's remaining recipients and the remaining messages, so as much is delivered as possible. A message with any failed recipient is not counted. `possibly_sent` is not surfaced, beyond the log.
- `open()`, `close()` and the context manager follow `BaseEmailBackend`. What they keep open is #283's client-reuse decision.

### Alternatives (rejected)

- **Refuse several recipients:** breaks `send_mail(recipient_list=[a, b])`, the most common multi-recipient call.
- **Send to the first recipient only:** silent loss of the other recipients.
- **Refuse `cc` but fan out `to` / `bcc`:** fan-out already loses the shared `To:` header for several `to`s too. One rule is easier to document than a split one.
- **Ignore attachments, `reply_to` or headers with a `warnings.warn` / log line:** a warning in production logs is easy to miss, and it silently loses content. Tightening it later would be a breaking change.
- **Refuse `from_email`:** Django always sets it.
- **`email.utils.parseaddr`:** its result for comma lists differs across Python versions (CVE-2023-27043 fix); `getaddresses` with an exactly-one check is deterministic.
- **Case-insensitive deduplication of the whole address:** local parts are case-sensitive, so it could drop a real mailbox.
- **Punycode-encoding IDN domains in the backend:** the server never converts domains, and v1 is ASCII-only by decision ([email/message-scope.md](docs/agents/email/message-scope.md)).
- **A `PIDGEY = {...}` dict setting (Anymail style):** Django's own mail settings are flat, and flat names map one-to-one onto environment variables.
- **Reusing `EMAIL_TIMEOUT` and the other `EMAIL_*` settings:** different meaning, and it couples the backend to SMTP settings it does not use.
- **A stable `Idempotency-Key` derived from the message:** Django has no stable message id before building the MIME message, and the library's per-`send` key already makes its own retries safe.
- **Building on django-anymail:** it adds runtime dependencies (`requests`, Anymail), against the zero-dependency rule, and a third-party project for one backend.
- **A separate `pidgey-client-django` distribution:** already rejected by the one-distribution decision ([packaging.md](docs/agents/specs/python-client/packaging.md)).
- **Swallowing refusals and configuration errors under `fail_silently=True`:** it would hide deployment and call-site bugs in exactly the projects that turned errors off.

### Edge cases

- Empty or `None` list: returns `0`. A message with no recipients: skipped.
- No `text` and no `html` (both empty): left to the API, `400 VALIDATION_FAILED`, a send failure like any other.
- A body over 1 MiB: `413 HTTP_413`, raised per request (the same for every recipient, so the first failure stops the batch unless `fail_silently`).
- Duplicate recipients across `to` / `cc` / `bcc`: sent once (local part exact, domain case-insensitive); `Jane@example.com` and `jane@example.com` are two recipients.
- An address with CR/LF, a comma list, group syntax or no `@`: the message is refused before any request.
- Lazy strings in the subject, body or addresses: converted with `str()`.
- A non-ASCII or IDN address: passed as is; the API refuses it (`VALIDATION_FAILED`), unlike Django's SMTP backend.
- `connection=` reuse (`with get_connection() as conn: ...`) works through `open()` / `close()` (#283).

### Backward compatibility

- A new, optional extra: no change for the core library or for Pidgey (no backend change).
- For a project switching from `smtp.EmailBackend` (Majora), the README lists what differs:
  - `From:` comes from Pidgey's SMTP connection, not `from_email`.
  - Display names are dropped.
  - Several recipients become separate copies, so there are no `Cc:` headers.
  - Attachments, `reply_to` and extra headers are refused.
  - The exceptions are `PidgeyError`, not `smtplib.SMTPException`. Majora's `except Exception` still catches them.
- Majora's current use (one recipient, plain text) is unaffected by any refusal.

### Testing strategy

Required cases handed to #279 (framework, server style) and #281 (CI jobs):

- **With Django:**
  - Django is a development dependency. The tests use `settings.configure()` (no Django project) and drive the real `send_mail`, `EmailMessage.send()` and `get_connection()` against the same real local server as the library tests.
  - Cases:
    - every row of the mapping table, including each address form and refusal, an html body with a text alternative, and an alternative type with parameters;
    - the fan-out order and deduplication;
    - each refusal, including that the batch is checked before any request;
    - the return count, with full success, a partial failure and an empty list;
    - `fail_silently` both ways, including that the failed request is logged without an address;
    - `ImproperlyConfigured` for a missing or invalid setting, also with `fail_silently=True`;
    - each setting and its keyword override.
- **Without Django:** the build smoke check (packaging.md) installs the wheel **without** the extra in a clean environment, imports `pidgey_client`, asserts `"django" not in sys.modules`, and asserts that `import pidgey_client.django` raises the `ImportError` with the install hint.
- **Django matrix** (constraint for #281): the backend tests run with Django 5.2 on the Python floor (3.11) and with the newest stable Django on the newest Python.

### Performance and security

The points not owned by #283:

- **Logging:**
  - Logger `pidgey_client.django`. Each failed request is logged at `WARNING`, with the error's `code`, `status_code`, `possibly_sent`, the message's index in the batch and the recipient's index within it.
  - **Never** an address, the subject, the body or the token. Recipients are personal data, and Django projects often ship logs to third parties.
  - Successful sends are not logged (the caller logs, as Majora does).
- **Fan-out cost:** a message with *n* recipients makes *n* sequential requests. `PIDGEY_TOTAL_TIMEOUT` bounds each request, not the batch, so the worst case is *n* × that bound. The README states it. A batch-wide deadline is not added in v1 (transactional mail, few recipients).
- **`From:` spoofing:** none possible through the backend, since `from_email` is ignored and the server sets `From:`.
