# Python Client: Testing and CI (spec)

Part of the [Python client spec](../python-client.md). How the Python client is tested and which
CI jobs run its checks. Its development image and static checks are in
[development.md](development.md); the Django backend's required test cases are in
[django.md > Testing](django.md#testing).

The model is the Node.js clients: real HTTP against an in-process server, 100 % coverage, a pack
smoke test, integration specs against a real Pidgey, and the `clients_checks` and
`clients_integration` CI jobs ([clients.md](../../clients.md#testing-approach),
[clients.md](../../clients.md#integration)).

## Decided

- **No real external service.** The tests never call a real external service (no real SMTP
  server, no public Pidgey, no package index).
- **Through `make tests`.** The checks run through `make tests`, like `make clients-checks` for
  the Node clients ([clients.md](../../clients.md#checks)).

## Tests

The Node clients' contract spec checks their fixtures against the committed OpenAPI document
([clients/nodejs.md](../../clients/nodejs.md#contract-spec)); how the Python client uses the
document is owned by [library.md](library.md#openapi-document).

The choice of HTTP layer requires transport cases against a real local server, and a build smoke
check that also proves the zero-dependency rule and checks which files ship
([packaging.md](packaging.md#constraints-handed-on)).

The surface, errors and retry policy add these required cases, beyond those of packaging.md:

- each row of the [failure classification](errors-and-retry.md#failure-classification) table;
- the [retry decision order](errors-and-retry.md#retry-policy-and-idempotency-key), including an
  unknown `SMTP_*` on `502`, `503` and `504`;
- `total_timeout` stopping before a backoff or an attempt that cannot fit, and cutting an
  attempt's deadline;
- the backoff cap, tested with a tiny `retry_delay` and a spy on the sleep, as Node;
- the [cleartext](library.md#cleartext-rule) exempt and non-exempt host set;
- the `base_url` userinfo and query refusals;
- the option type checks (`True` refused as an `int`);
- the stale-connection probe: the server closes an idle keep-alive connection, then the next
  `send` succeeds on a fresh one;
- a `PidgeyError` pickle round trip;
- a non-ASCII body sent as UTF-8;
- `__version__` equal to `pyproject.toml`;
- the generated types up to date, and the contract test
  ([library.md](library.md#openapi-document)).

The Django backend adds its own required cases ([django.md > Testing](django.md#testing), #277):

- **with Django** (a development dependency, `settings.configure()`, the real `send_mail`,
  `EmailMessage.send()` and `get_connection()` against the same real local server): every row of
  the mapping table, the fan-out order and deduplication, each refusal (the batch checked before
  any request), the return count, `fail_silently` both ways (the failed request logged without an
  address), `ImproperlyConfigured` also with `fail_silently=True`, and each setting and its
  keyword override;
- **without Django:** in the build smoke check, the wheel installed without the extra,
  `"django" not in sys.modules` after importing `pidgey_client`, and the `ImportError` install
  hint for `import pidgey_client.django`.

**Pending decision** (#279): which test framework is used, does it exercise HTTP against a real local server or mocked HTTP, which coverage tool and threshold apply, does a build smoke check install the sdist and wheel and import them, and do integration tests run against a real Pidgey?

## CI

The matrix is the floor (3.11), the house version (3.12) and the newest stable minor, with
integration and coverage on the house version ([packaging.md](packaging.md#python-versions)).

**Django matrix** (constraint from #277, [django.md > Testing](django.md#testing)): the Django
backend's tests run with Django 5.2 on the Python floor (3.11) and with the newest stable Django
on the newest Python.

**Pending decision** (#281): which CircleCI jobs run the Python client's checks, on which Python versions, and is its coverage uploaded?
