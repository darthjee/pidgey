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

| Issue | Question | File |
| --- | --- | --- |
| #273 | Does the package live in this repository (`clients/python/`) or in its own repository, what are its PyPI distribution name and import name, and is the PyPI name reserved before the first release? | [packaging.md > Location and names](python-client/packaging.md#location-and-names) |
| #274 | What is the `requires-python` floor, is there an upper bound, which Python versions are tested, and when is the floor raised? | [packaging.md > Python versions](python-client/packaging.md#python-versions) |
| #275 | Which HTTP layer does the library use (standard library or a dependency), which extras does it declare, which build backend builds it, and which tool manages and locks its development dependencies? | [packaging.md > Dependencies](python-client/packaging.md#dependencies) |
| #276 | Which exception class or classes does the client raise, with which attributes, and which client-local codes cover configuration, network and invalid-response failures? | [errors-and-retry.md > Error class and codes](python-client/errors-and-retry.md#error-class-and-codes) |
| #276 | How does the client classify failures as ambiguous or not (a `possiblySent` flag or an equivalent), and which transport failures prove that nothing was sent? | [errors-and-retry.md > Failure classification](python-client/errors-and-retry.md#failure-classification) |
| #276 | Does the client retry by default, which codes does it retry, with what backoff, is an ambiguous failure retried only on opt-in, and is one `Idempotency-Key` sent per `send` across its attempts? | [errors-and-retry.md > Retry policy and Idempotency-Key](python-client/errors-and-retry.md#retry-policy-and-idempotency-key) |
| #276 | What are the constructor options (names, defaults, validation) and the `send` signature and result, and does the client validate the message locally or leave validation to the API? | [library.md > Surface](python-client/library.md#surface) |
| #276 | Which request headers does the client send (an `Idempotency-Key` on every call, a caller key option, a `User-Agent`)? | [library.md > Request headers](python-client/library.md#request-headers) |
| #276 | What are the timeouts (connect, read, per attempt, whole call) and their defaults, and how is a redirect handled? | [library.md > Timeouts and redirects](python-client/library.md#timeouts-and-redirects) |
| #276 | Does the client refuse cleartext `http:` on a non-loopback host without an explicit opt-in, and which hosts count as loopback? | [library.md > Cleartext rule](python-client/library.md#cleartext-rule) |
| #276 | How does the client use the OpenAPI document for its types (generated, hand-written, or none), and does it ever read it at runtime? | [library.md > OpenAPI document](python-client/library.md#openapi-document) |
| #277 | What are the extra's name and the backend's module path, which settings does it read and with which defaults, how does it map Django messages the v1 API cannot carry (several recipients, `cc`/`bcc`, a custom `from_email`, `reply_to`, extra headers, attachments), what do `send_messages`, `fail_silently` and a partial failure return or raise, which Django versions are supported, and how is it tested? | [django.md > Backend](python-client/django.md#backend) |
| #278 | Which docker image does the Python client develop and test in, which docker-compose service runs it, and which `Makefile` targets (run by `make tests`) does it add? | [development.md > Development environment](python-client/development.md#development-environment) |
| #279 | Which test framework is used, does it exercise HTTP against a real local server or mocked HTTP, which coverage tool and threshold apply, does a build smoke check install the sdist and wheel and import them, and do integration tests run against a real Pidgey? | [testing.md > Tests](python-client/testing.md#tests) |
| #280 | Which linter, formatter and type checker does the Python client use, and does the package ship a `py.typed` marker? | [development.md > Lint and types](python-client/development.md#lint-and-types) |
| #281 | Which CircleCI jobs run the Python client's checks, on which Python versions, and is its coverage uploaded? | [testing.md > CI](python-client/testing.md#ci) |
| #282 | How is the package published (Trusted Publishing from CircleCI or GitHub Actions, or a scoped token), what triggers a release, which release scripts exist and how are they tested, what are the versioning and breaking-change rules and the changelog, and how is the first release made? | [packaging.md > Releases](python-client/packaging.md#releases) |
| #283 | Where does the backend read the token from (setting name, environment), how is it kept out of Django's debug and error reports, and does the backend reuse one client across `send_messages` calls? | [django.md > Security and performance](python-client/django.md#security-and-performance) |
| #283 | How does the client keep the token out of logs, `repr()` and exception messages, reuse connections, cap response bodies, and behave when one client is shared across threads? | [library.md > Performance and security](python-client/library.md#performance-and-security) |
| #284 | Which agent owns the Python client, and with what scope? | [Ownership](#ownership) |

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
