# Python Client: Django Email Backend (spec)

Part of the [Python client spec](../python-client.md). An optional Django email backend built
on the library of [library.md](library.md), so a Django project sends its email through Pidgey
without changing its code. First consumer: Majora's Django backend, which sends email with
`django.core.mail.send_mail`.

## Decided

- **A Django email backend**: a subclass of
  `django.core.mail.backends.base.BaseEmailBackend`, so `send_mail`, `EmailMessage.send()` and
  every other caller of Django's mail API go through it.
- **Shipped with the library as an optional extra.** It lives in the same distribution as the
  library; installing the extra pulls Django support in, a plain install does not
  ([packaging.md](packaging.md#dependencies)). It is the only extra the distribution declares,
  and its version range has a floor only ([packaging.md](packaging.md#extras)).
- **Django is imported only by the backend's module.** The core client never imports Django, so
  it works without Django installed and without Django settings
  ([library.md](library.md#decided)).
- **Settings only.** A Django project switches to Pidgey by changing its settings
  (`EMAIL_BACKEND` and the backend's own settings); no code change. Wiring it into Majora
  happens in Majora's repository, not in this epic.
- **v1 fields only.** The backend sends through the library, so each request carries only `to`
  (one address), `subject`, `text` and `html`
  ([library.md](library.md#decided)); the `From:` header is set by the server. A Django message
  can carry more (several recipients, `cc`/`bcc`, a `from_email`, `reply_to`, extra headers,
  attachments); how the backend treats them is pending below.

## Backend

Django's contract for a backend: `send_messages(email_messages)` returns the number of messages
sent, and with `fail_silently=True` it must not raise on a send failure.

The supported Django range must include Django 5.2 LTS, the only line that runs on the 3.11 floor
([packaging.md](packaging.md#python-versions)). The extra is the distribution's only one and
declares Django with a floor and no upper cap ([packaging.md](packaging.md#extras)).

The client's options are in [library.md](library.md#surface). Among those the backend may expose
as settings is `total_timeout`, which bounds a whole `send`, for example under a web worker's
timeout ([library.md](library.md#timeouts-and-redirects)).

**Pending decision** (#277): what are the extra's name and the backend's module path, which settings does it read and with which defaults, how does it map Django messages the v1 API cannot carry (several recipients, `cc`/`bcc`, a custom `from_email`, `reply_to`, extra headers, attachments), what do `send_messages`, `fail_silently` and a partial failure return or raise, which Django versions are supported, and how is it tested?

## Security and performance

The library's own rules (token handling, connection reuse, body caps, thread-safety) are owned by
[library.md](library.md#performance-and-security). The point specific to Django is where the
token lives: in the project's settings, which Django shows in its debug and error reports unless
the setting's name is filtered.

**Pending decision** (#283): where does the backend read the token from (setting name, environment), how is it kept out of Django's debug and error reports, and does the backend reuse one client across `send_messages` calls?
