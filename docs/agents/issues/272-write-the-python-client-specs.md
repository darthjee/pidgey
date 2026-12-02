# Issue: Write the Python client specs

## Description

First sub-issue of epic #271: write the specs of the Python client library for Pidgey's `/v1` API (and its optional Django email backend) as a hub `docs/agents/specs/python-client.md` plus detail files under `docs/agents/specs/python-client/`, transcribing what epic #271 already decides and marking everything else as a pending decision owned by one enhancement sub-issue. Docs only: no code, CI or agent change.

- Parent epic: #271. Every enhancement sub-issue of #271 (#273–#284) edits these files.
- Owner: `product-owner`.
- The spec files are temporary: #286 folds them into the as-built docs and removes them.

## Problem

Epic #271 decides to build and publish a Python client (first consumer: Majora's Django backend, which sends email with `django.core.mail.send_mail` and has no runtime HTTP client). Its decisions and open questions live only in the epic body. The enhancement sub-issues need one shared, versioned source in the repository to edit. The Node client went through the same flow (#224 wrote `docs/agents/specs/node-client*`, later folded into `docs/agents/clients/` by #229); `docs/agents/specs.md` currently records "No spec in progress".

## Expected Behavior

- The hub and the detail files below exist, in English, consistent with #271 and with the as-built docs (`docs/agents/api/endpoints/sending.md`, `docs/agents/api/endpoints/openapi.md`, `docs/agents/api/conventions/errors.md`, `docs/agents/email/failures.md`, `docs/agents/email/message-scope.md`, `docs/agents/clients.md`).
- `docs/agents/specs.md`'s `## Specs` table lists `docs/agents/specs/python-client.md`, and its "No spec in progress." line is removed.
- Every open item is a pending-decision marker owned by exactly one of #273–#284 (see [Pending decisions](#pending-decisions)), and the hub lists them all.
- No code, CI, Makefile, agent definition or as-built doc changes.

## Solution

### Scope (what the spec states as decided)

In scope, decided by #271:

- A Python library for **`POST /v1/messages` only**, sending only the v1 fields (`to` — a single address —, `subject`, `text`, `html`); the `From:` header is set by the server.
- An **optional Django email backend** (a `BaseEmailBackend` subclass) shipped with the library as an optional extra, so a Django project switches to Pidgey with settings only. Its details are pending (#277).
- **Publishing to PyPI**, with a TestPyPI dry run. The mechanism is pending (#282).
- The library's docs, its specialist agent, its checks in `make tests` and CI, and its release pipeline — each detailed by its enhancement sub-issue.

Out of scope (non-goals stated in the hub):

- **A Python command-line client.** `pidgey-cli` (npm) already covers the command line.
- **An async API.** The first version is synchronous (Django's `send_mail` and gunicorn sync workers are synchronous). #275 must only avoid a choice that blocks adding async later.
- **Admin API.** Organizations, users, API tokens and SMTP connections are cookie-session only, as for the Node client.
- **Future message fields.** Several recipients, `cc`/`bcc`, `reply_to`, custom headers, `from` override, attachments and templates (the pending items of `docs/agents/email/message-scope.md`). Supporting a new API field is a client release. How the Django backend handles Django messages that carry them is decided in #277.
- **Backend changes.** The client consumes the existing API and the existing `GET /v1/openapi.json`; no endpoint, payload or error changes.
- **Changes in consumer projects.** Wiring the client into Majora (dependency, `EMAIL_BACKEND`, settings) happens in Majora's repository, not in this epic.

### Files

| File | Content | Pending owners |
| --- | --- | --- |
| `docs/agents/specs/python-client.md` | Hub: status line, purpose, first consumer, scope and non-goals, index of the files below, the full list of pending decisions, ownership (specialist agent). | #284 |
| `python-client/library.md` | The client: construction options, `send`, the v1 field whitelist, request headers, success result, timeouts, redirects, cleartext rule, use of the OpenAPI document (types, contract). | #276, #283 |
| `python-client/errors-and-retry.md` | Error class(es) and codes, failure classification, retry policy and `Idempotency-Key`. | #276 |
| `python-client/django.md` | The optional Django email backend: packaging as an extra, settings, message mapping, `fail_silently`, supported Django versions. | #277, #283 |
| `python-client/packaging.md` | Location, distribution and import names, name reservation, Python version support, runtime dependencies and extras, build backend, versioning, PyPI/TestPyPI release. | #273, #274, #275, #282 |
| `python-client/development.md` | Docker image, docker-compose service, Makefile targets, lint, formatter, type checking, `py.typed`. | #278, #280 |
| `python-client/testing.md` | Test approach, coverage, build smoke check, integration tests, CI jobs. | #279, #281 |

Decisions on the layout:

- **No separate `openapi.md`** (the Node spec had one because the OpenAPI document and its route were built in that epic). The document now exists and is described as built in `docs/agents/api/endpoints/openapi.md`; the Python client only consumes it, so its use lives in `library.md` (types) and `testing.md` (contract test).
- **Django in its own file**, not in `library.md`: it is an optional extra with its own dependency, settings and tests, and #277 owns it alone.
- **Ownership (the agent) in the hub**, not in a detail file: it is a one-paragraph decision.
- The layout is a proposal: if a file grows to mix topics, split it further and index the new file from the hub.

### Hub status line

The hub opens with a status line, as the Node hub did: "Spec of a feature **not built yet**. Parent epic: #271 ("Create and publish a Python client for Pidgey")." Each later sub-issue that changes the state (implementation started, first release) updates it.

### Pending decisions

Each marker is written `**Pending decision** (#<issue>): <one-line question>`, in the file where the decision will land, so each enhancement sub-issue finds and replaces only its own markers. The hub lists every marker with its issue.

| Issue | Topic | File |
| --- | --- | --- |
| #273 | Package name and location (in-repo `clients/python/` vs. own repository; PyPI and import names; name reservation) | `packaging.md` |
| #274 | Python version support (floor, upper bound, tested versions, raising policy) | `packaging.md` |
| #275 | Dependencies (HTTP layer, extras, build backend, dependency/lock tool) | `packaging.md` |
| #276 | Parity with the Node client (public surface, errors, retries, idempotency, cleartext, redirects, OpenAPI use) | `library.md`, `errors-and-retry.md` |
| #277 | Django adapter (packaging, settings, message mapping, `fail_silently`, Django versions) | `django.md` |
| #278 | Development docker image (image, compose service, Makefile targets) | `development.md` |
| #279 | Tests (framework, real server vs. mocks, coverage, build smoke check, integration) | `testing.md` |
| #280 | Lint (linter, formatter, type checker, `py.typed`) | `development.md` |
| #281 | CI (jobs, version matrix, coverage upload) | `testing.md` |
| #282 | Release flow (publish mechanism, trigger, TestPyPI, scripts, versioning, changelog) | `packaging.md` |
| #283 | Performance and security (token handling, connection reuse, body caps, thread-safety) | `library.md`, `django.md` |
| #284 | Specialist agent | hub |

Cross-cutting items: a question that touches more than one topic has **one** owning marker, in the owning issue's file; the other files link to it instead of repeating it (e.g. the Python version of the docker image links to #274's marker).

### Conventions

- **Mirror the former Node client specs** (see #224) and `docs/agents/clients.md` in structure and tone.
- **Source of truth.** Once merged, the spec files are the source of truth; the #271 body is not kept in sync.
- **Conflicts.** On a conflict between #271 and the as-built docs, the as-built docs win for current behaviour. Known conflict, resolved in the spec: #271's research notes sample `from`, several `to`, `cc` and `bcc`; the spec states the v1 fields only, and how the Django backend maps the rest is pending (#277). Any other conflict found is raised on the PR, not resolved silently.
- **As-built docs untouched.** `docs/agents/clients.md` keeps its "Other languages" non-goal until #286 folds the specs in; the hub states that epic #271 lifts it for Python.
- **Examples** use placeholder tokens (`pdg_example…`) and `example.com` hosts only; no real token, host or Majora production value.

### Verification

Docs only, so no test is added and `make tests` is unaffected. The PR is checked by hand (no link checker exists in the repository):

- every relative link in the new files resolves to an existing file or heading;
- every `**Pending decision** (#N)` marker cites one of #273–#284, and the hub's list matches the markers found by `grep -rn "Pending decision" docs/agents/specs/python-client*` exactly;
- each of #273–#284 owns at least one marker;
- no file outside `docs/agents/specs.md` and `docs/agents/specs/python-client*` changes.

### Performance & security

Not applicable beyond the examples rule above: the change adds documentation only.

## Benefits

- The enhancement sub-issues (#273–#284) each edit one shared, versioned source and find their own pending markers, instead of working from the epic body.
- The implementation sub-issues (#285) start from reviewed specs with no open decision, so nothing is implemented by guessing.
- Scope and non-goals (no Python CLI, no async API, no Majora wiring, v1 fields only) are written down before any code exists.
