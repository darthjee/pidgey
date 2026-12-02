# Python Client (spec)

Spec of a feature **not built yet**. Parent epic: #271 ("Create and publish a Python client for
Pidgey").

Pidgey exposes a JSON API authenticated by scoped API tokens, and ships a Node.js client
([clients.md](../clients.md)), but no Python one. A Python consumer hand-rolls the request body
of `POST /v1/messages`, the `Authorization: Bearer` header, the decoding of the success body and
of the error envelope, and the decision of whether an `SMTP_*` failure may be retried. This spec
defines:

- a Python **library** covering `POST /v1/messages` only ([library.md](python-client/library.md));
- an optional **Django email backend**, shipped with the library as an optional extra
  ([django.md](python-client/django.md));
- its packaging and **publication on PyPI** ([packaging.md](python-client/packaging.md)), its
  development tooling ([development.md](python-client/development.md)) and its tests and CI
  ([testing.md](python-client/testing.md)).

**First consumer:** Majora's Django backend. It sends email with `django.core.mail.send_mail`
and has no runtime HTTP client, so the Django backend lets it switch to Pidgey with settings
only.

The current API contract the client consumes is described as built in
[api/endpoints/sending.md](../api/endpoints/sending.md),
[api/endpoints/openapi.md](../api/endpoints/openapi.md),
[api/conventions/errors.md](../api/conventions/errors.md),
[email/failures.md](../email/failures.md) and
[email/message-scope.md](../email/message-scope.md). Where this spec and those docs disagree on
current behaviour, the as-built docs win.

## Scope

In scope (decided by #271):

- A Python library for **`POST /v1/messages` only**, sending only the v1 fields: `to` (a single
  address), `subject`, `text`, `html`. The `From:` header is set by the server (the active SMTP
  connection's `fromAddress`).
- An **optional Django email backend** (a `BaseEmailBackend` subclass) shipped with the library
  as an optional extra, so a Django project switches to Pidgey with settings only. Its details
  are pending ([django.md](python-client/django.md)).
- **Publishing to PyPI**, with a TestPyPI dry run. The mechanism is pending
  ([packaging.md](python-client/packaging.md)).
- The library's docs, its specialist agent, its checks in `make tests` and CI, and its release
  pipeline, each detailed by its enhancement sub-issue.

Out of scope (non-goals of the epic):

- **A Python command-line client.** `pidgey-cli` (npm, [clients/cli.md](../clients/cli.md))
  already covers the command line.
- **An async API.** The first version is synchronous: Django's `send_mail` and gunicorn sync
  workers are synchronous. The choice of HTTP layer must only avoid blocking an async API later
  ([packaging.md](python-client/packaging.md)).
- **Admin API.** No organization, user, API-token or SMTP-connection management: those routes
  are cookie-session only, as for the Node client.
- **Future message fields.** Several recipients, `cc`/`bcc`, `reply_to`, custom headers, `from`
  override, attachments and templates (the pending items of
  [email/message-scope.md](../email/message-scope.md#pending-decisions-future-scope)). Supporting
  a new API field is a client release. How the Django backend handles Django messages that carry
  them is pending ([django.md](python-client/django.md)).
- **Backend changes.** The client consumes the existing API and the existing
  `GET /v1/openapi.json`; no endpoint, payload, response, error code or header changes.
- **Changes in consumer projects.** Wiring the client into Majora (dependency, `EMAIL_BACKEND`,
  settings) happens in Majora's repository, not in this epic.

[clients.md](../clients.md#scope) lists "Other languages" as a non-goal of the clients. Epic
#271 lifts it for Python; `clients.md` is updated when the as-built docs absorb this spec (#286).

## Files

| File | Content |
| --- | --- |
| [library.md](python-client/library.md) | The client: construction options, `send`, the v1 field whitelist, request headers, the success result, timeouts, redirects, the cleartext rule, the use of the OpenAPI document. |
| [errors-and-retry.md](python-client/errors-and-retry.md) | The error class(es) and codes, the failure classification, the retry policy and `Idempotency-Key`. |
| [django.md](python-client/django.md) | The optional Django email backend: packaging as an extra, settings, message mapping, `fail_silently`, supported Django versions. |
| [packaging.md](python-client/packaging.md) | Location, distribution and import names, name reservation, Python version support, runtime dependencies and extras, build backend, versioning, the PyPI and TestPyPI release. |
| [development.md](python-client/development.md) | Docker image, docker-compose service, `Makefile` targets, linter, formatter, type checking, `py.typed`. |
| [testing.md](python-client/testing.md) | Test approach, coverage, build smoke check, integration tests, CI jobs. |

The layout is a proposal: a file that grows to mix topics is split further, and the new file is
indexed here.

## Ownership

The Python client gets a specialist agent, as `clients/nodejs/` and `clients/cli/` have the
`nodejs` and `cli` agents ([clients.md](../clients.md#owners)).

**Pending decision** (#284): which agent owns the Python client, and with what scope?

## Pending decisions

Every open item is marked `**Pending decision** (#<issue>): <question>` in the file where the
decision will land; each enhancement sub-issue finds and replaces its own markers. A question
that touches several topics has **one** owning marker, in the owning issue's file; the other
files link to it instead of repeating it.

| Issue | Topic | File |
| --- | --- | --- |
| #273 | Package name and location (in-repo `clients/python/` or its own repository; PyPI and import names; name reservation). | [packaging.md](python-client/packaging.md) |
| #274 | Python version support (floor, upper bound, tested versions, raising policy). | [packaging.md](python-client/packaging.md) |
| #275 | Dependencies (HTTP layer, extras, build backend, dependency and lock tool). | [packaging.md](python-client/packaging.md) |
| #276 | Parity with the Node client (public surface, errors, retries, idempotency, cleartext, redirects, OpenAPI use). | [library.md](python-client/library.md), [errors-and-retry.md](python-client/errors-and-retry.md) |
| #277 | Django adapter (packaging, settings, message mapping, `fail_silently`, Django versions). | [django.md](python-client/django.md) |
| #278 | Development docker image (image, compose service, `Makefile` targets). | [development.md](python-client/development.md) |
| #279 | Tests (framework, real server or mocks, coverage, build smoke check, integration). | [testing.md](python-client/testing.md) |
| #280 | Lint (linter, formatter, type checker, `py.typed`). | [development.md](python-client/development.md) |
| #281 | CI (jobs, version matrix, coverage upload). | [testing.md](python-client/testing.md) |
| #282 | Release flow (publish mechanism, trigger, TestPyPI, scripts, versioning, changelog). | [packaging.md](python-client/packaging.md) |
| #283 | Performance and security (token handling, connection reuse, body caps, thread-safety). | [library.md](python-client/library.md), [django.md](python-client/django.md) |
| #284 | Specialist agent. | [Ownership](#ownership) |

## Conventions

- **Source of truth.** From the merge of this spec on, these files are the source of truth for
  the epic; the body of #271 is not kept in sync. A decision that changes during implementation
  updates these files first (while they exist), then the as-built docs.
- **Temporary.** The specs are folded into the as-built docs (`docs/agents/clients.md` and its
  detail files) and removed by #286, with their row in [specs.md](../specs.md).
- **Conflicts.** On a conflict between #271 and the as-built docs, the as-built docs win for
  current behaviour. Known conflict, resolved here: #271's research notes sample `from`, several
  `to`, `cc` and `bcc`; this spec keeps the v1 fields only, and how the Django backend maps the
  rest is pending ([django.md](python-client/django.md)).
- **Examples** use placeholder tokens (`pdg_example…`) and `example.com` hosts only; no real
  token, host or Majora production value.
