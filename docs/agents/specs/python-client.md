# Python Client (spec)

Spec of a feature **built in part**: the library core (#349), its retries (#350), the Django
email backend (#351), the integration tests (#352), the release scripts, changelog and build
smoke check (#353), the CircleCI release jobs (#354) and the backend's shared client cache and
token hygiene (#363) are built and described in
[clients/python.md](../clients/python.md); the rest is not, including the first release (#355).
The release jobs are tag-only and have never run, so only the yanked `0.0.0` name placeholder is
on PyPI. Parent epic: #271 ("Create and publish a Python client for Pidgey").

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
  connection's `fromAddress`). The optional `integration` selector was added after the epic
  (#315, [library.md](python-client/library.md#surface)).
- An **optional Django email backend** (a `BaseEmailBackend` subclass) shipped with the library
  as an optional extra, so a Django project switches to Pidgey with settings only: the
  `[django]` extra, `pidgey_client.django.EmailBackend`, Django 5.2 and later
  ([django.md](python-client/django.md#backend)).
- **Publishing to PyPI**, with a TestPyPI dry run on every release: CircleCI with project-scoped
  API tokens, released by the tag `pidgey-client-python-vX.Y.Z`
  ([packaging.md > Releases](python-client/packaging.md#releases)).
- The library's docs, its specialist agent, its checks in `make tests` and CI, and its release
  pipeline, each detailed by its enhancement sub-issue.

Out of scope (non-goals of the epic):

- **A Python command-line client.** `pidgey-cli` (npm, [clients/cli.md](../clients/cli.md))
  already covers the command line.
- **An async API.** The first version is synchronous: Django's `send_mail` and gunicorn sync
  workers are synchronous. The chosen HTTP layer, the standard library's `http.client`, does not
  block adding an async API later ([packaging.md](python-client/packaging.md#http-layer)).
- **Admin API.** No organization, user, API-token or SMTP-connection management: those routes
  are cookie-session only, as for the Node client.
- **Future message fields.** Several recipients, `cc`/`bcc`, `reply_to`, custom headers, `from`
  override, attachments and templates (the pending items of
  [email/message-scope.md](../email/message-scope.md#pending-decisions-future-scope)). Supporting
  a new API field is a client release. The Django backend fans several recipients out into one
  request per recipient, ignores `from_email`, and refuses `reply_to`, extra headers and
  attachments ([django.md](python-client/django.md#message-mapping)).
- **Backend changes.** The client consumes the existing API and the existing
  `GET /v1/openapi.json`; no endpoint, payload, response, error code or header changes.
- **Changes in consumer projects.** Wiring the client into Majora (dependency, `EMAIL_BACKEND`,
  settings) happens in Majora's repository, not in this epic.

[clients.md](../clients.md#scope) lists "Other languages" as a non-goal of the clients. Epic
#271 lifts it for Python; `clients.md` is updated when the as-built docs absorb this spec (#286).

## Files

| File | Content |
| --- | --- |
| [library.md](python-client/library.md) | The client: construction options, `send`, the v1 field whitelist, request headers, the success result, timeouts (including `total_timeout`), redirects, the cleartext rule, TLS, the use of the OpenAPI document, the deviations from the Node client. |
| [errors-and-retry.md](python-client/errors-and-retry.md) | The `PidgeyError` class and its codes, the failure classification, the retry policy and `Idempotency-Key`. |
| [django.md](python-client/django.md) | The optional Django email backend: packaging as an extra, supported Django versions, settings, message mapping, `send_messages` and `fail_silently` semantics, required test cases, logging. |
| [packaging.md](python-client/packaging.md) | Location, distribution and import names, name reservation, Python version support, runtime dependencies and extras, build backend, development tooling lock, versioning, the PyPI and TestPyPI release. |
| [development.md](python-client/development.md) | Docker image, docker-compose service, `Makefile` targets, linter, formatter, type checking, `py.typed`. |
| [agent.md](python-client/agent.md) | The `python` specialist agent: when it is created, its name, scope, boundaries with `infra` and the other agents, the contents of its definition, the files its creation updates, and the rejected alternatives. |
| [testing.md](python-client/testing.md) | Test framework, layout, local test server, coverage, fast time handling, Django test setup, build smoke check with its expected-file lists, integration tests, CI jobs. |

The layout is a proposal: a file that grows to mix topics is split further, and the new file is
indexed here.

## Ownership

The Python client gets a specialist agent, as `clients/nodejs/` and `clients/cli/` have the
`nodejs` and `cli` agents ([clients.md](../clients.md#owners)).

The `python` agent owns `clients/python/`, the Django backend included. It is created by the
first implementation sub-issue of the epic, before the scaffold. Name, scope, boundaries and the
rejected alternatives are in [agent.md](python-client/agent.md) (#284).

## Pending decisions

Every open item is marked `**Pending decision** (#<issue>): <question>` in the file where the
decision will land; each enhancement sub-issue finds and replaces its own markers. A question
that touches several topics has **one** owning marker, in the owning issue's file; the other
files link to it instead of repeating it.

Parity with the Node client is decided (#276;
[deviations](python-client/library.md#deviations-from-the-node-client)). It handed
constraints to later sub-issues: connection sharing across `fork()`, the response body cap and
`repr()` safety are decided by #283
([library.md](python-client/library.md#performance-and-security),
[django.md](python-client/django.md#security-and-performance)); the required test cases
(decided by #279, [testing.md](python-client/testing.md#tests)); the type generator, `jsonschema`,
ruff, mypy and `django-stubs` as development dependencies (decided by #280,
[development.md](python-client/development.md#lint-and-types)). Its `total_timeout` is the
Django setting `PIDGEY_TOTAL_TIMEOUT` (#277, [django.md](python-client/django.md#settings)). The
CI is decided (#281, [testing.md > CI](python-client/testing.md#ci)); it adds a Python-version
split of Django in the development group and `coverage lcov` in `python_checks.sh`. The release
flow is decided (#282, [packaging.md > Releases](python-client/packaging.md#releases)): publish
mechanism, tag, job chain, release scripts, changelog, versioning, rollback and first release;
executor decided by #285
([packaging.md > Trigger and job chain](python-client/packaging.md#trigger-and-job-chain)).
The performance and security considerations are decided (#283): token secrecy (the wrapped token,
frame-free cause chains, redaction of the raw, JSON-escaped and URL-encoded forms), a
lock-protected and fork-safe connection pool, the 64 KiB response cap, `PIDGEY_TOKEN` as the only
token source, debug-report filtering and a bounded (LRU) process-wide client cache for the Django
backend. The specialist agent is decided (#284, [agent.md](python-client/agent.md)).

No decision is pending.

## Conventions

- **Source of truth.** From the merge of this spec on, these files are the source of truth for
  the epic; the body of #271 is not kept in sync. A decision that changes during implementation
  updates these files first (while they exist), then the as-built docs.
- **Temporary.** The specs are folded into the as-built docs (`docs/agents/clients.md` and its
  detail files) and removed by #286, with their row in [specs.md](../specs.md).
- **Conflicts.** On a conflict between #271 and the as-built docs, the as-built docs win for
  current behaviour. Known conflict, resolved here: #271's research notes sample `from`, several
  `to`, `cc` and `bcc`; this spec keeps the v1 fields only, and the Django backend maps the rest
  as decided in [django.md > Message mapping](python-client/django.md#message-mapping).
- **Examples** use placeholder tokens (`pdg_example…`) and `example.com` hosts only; no real
  token, host or Majora production value.
