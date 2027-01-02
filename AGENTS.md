# Pidgey

Pidgey is an email-delivery service written in plain PHP. It sends transactional
email through generic SMTP connections configured per organization, exposes a JSON
API (authenticated by scoped API tokens) for sending messages, and ships a React
administrative UI to manage organizations, users, SMTP connections, and API tokens.

## Documentation entry point (mandatory)

The area docs under `docs/agents/` are the entry point for work on the codebase; see
[Documentation](#documentation). They are indexed in [`docs/agents/specs.md`](docs/agents/specs.md).
The guides under `docs/guides/`, indexed by [`docs/README.md`](docs/README.md), are the entry
point for consumers of Pidgey.

## Rules for agents

1. **Read the relevant docs before writing code.** Find the area in
   [Documentation](#documentation) or the `specs.md` hub, then read its hub and the
   detail files that apply.
2. **Docs describe the system as built.** When a change alters behaviour or a decision,
   update the affected docs in `docs/agents/` in the same change set as the code, and the
   affected files of `docs/guides/` too: the API guide when it alters the public `/v1` surface
   or the token-acquisition path, a client guide when it alters that client's options or
   behaviour. The agent that changes behaviour updates the guide it owns; for a guide it does
   not own (e.g. `backend` altering `/v1`), the guide's owner updates it and `architect`
   dispatches that owner in the same task. A change to the public `/v1` surface also triggers a
   check of every client guide. Guide owners: `product-owner` for `docs/guides/pidgey-api/` and
   `docs/README.md`, `nodejs` for `docs/guides/pidgey-nodejs/`,
   `python` for `docs/guides/pidgey-python/`; `architect` owns no guide files and
   only routes guide work.
3. **Respect pending decisions.** Items marked "Pending decision" must not be
   implemented by guessing; raise them or record the decision in the doc first.

## Documentation

Project documentation lives under [`docs/agents/`](docs/agents/); the consumer-facing guides live under [`docs/guides/`](docs/guides/):

| File | Contents |
|------|----------|
| [Docs hub](docs/agents/specs.md) | Index of the area docs, which describe the system as built. |
| [Overview](docs/agents/overview.md) | What Pidgey is and is not, goals, component map, terminology. |
| [Persistence](docs/agents/persistence.md) | Runtime database connection, transactions, initial schema migrations, entities, repositories and their tests. |
| [Request Handler](docs/agents/request-handler.md) | How HTTP requests flow through the backend: Apache rewrite, front controller, request/response, routing, request handlers, middlewares. |
| [Docker](docs/agents/docker.md) | Image layers, docker-compose services, volumes, Makefile targets. |
| [Organizations](docs/agents/organizations.md) | Organizations, users, bootstrap flow, organization scope, data model. |
| [Email](docs/agents/email.md) | SMTP connections, synchronous send flow, message scope, failure handling. |
| [API](docs/agents/api.md) | JSON API v1 surface, token authentication and scopes, conventions. |
| [Frontend](docs/agents/frontend.md) | React admin UI stack, layout, client layer, screens, build. |
| [Clients](docs/agents/clients.md) | Client packages under `clients/`: the `pidgey-client` Node.js library and the `pidgey-cli` command-line client, their checks and CI job. |
| [Scripts](docs/agents/scripts.md) | Operational scripts under `scripts/`: version bump, release, OpenAPI breaking-change check, and how to use them. |
| [Folder Structure](docs/agents/folder-structure.md) | Top-level directory layout and the role of each folder. |
| [Architecture](docs/agents/architecture.md) | Source layout, modules, code style, and implementation guidelines. |
| [Flow](docs/agents/flow.md) | Main runtime flow of the application. |
| [Deployment](docs/agents/deployment.md) | How the production deployment works as implemented: pipeline, variables, server, operations, known gaps. |
| [Contributing](docs/agents/contributing.md) | Commit guidelines, PR standards, code organization, and refactoring rules. |
| [Plans](docs/agents/plans/) | Implementation plans for ongoing or upcoming features. |
| [Issues](docs/agents/issues/) | Detailed issue files. |
| [Pidgey API guide](docs/guides/pidgey-api/README.md) | Consumer-facing guide for third-party client authors: tokens, sending, idempotency, errors, retries, limits. Owner: `product-owner`. |
| [Pidgey Node.js client guide](docs/guides/pidgey-nodejs/README.md) | Consumer-facing guide for users of the `pidgey-client` library: installation, authentication, sending, idempotency, errors, retries, compatibility. Owner: `nodejs`. |
| [Pidgey Python client guide](docs/guides/pidgey-python/README.md) | Consumer-facing guide for users of the `pidgey-client` PyPI package: installation, authentication, sending, the Django email backend, idempotency, errors, retries, compatibility. Owner: `python`. |

### Issues (`docs/agents/issues/`)

Each file documents an issue in detail. Naming convention:

```
docs/agents/issues/<issue_id>_<issue_name>.md
```

Example: `docs/agents/issues/5_release_docker_image.md` for issue #5.

### Plans (`docs/agents/plans/`)

Each plan is a directory named after the issue ID and topic, containing one or more related files:

```
docs/agents/plans/<issue_id>_<topic>/<related_files>.md
```

Example: `docs/agents/plans/12_add-auth/plan.md` for issue #12.

### Specs (`docs/agents/specs/`)

Forward-looking designs that guide future work but are not implemented yet. Unlike issues and plans, a spec is not tied to one issue: it records the agreed direction, prerequisites, and open points for a later change. Naming convention (kebab-case topic):

```text
docs/agents/specs/<topic>.md
```

Example: `docs/agents/specs/user-authentication.md`.

A large spec may be split into an index file plus parts, in a folder named after the topic:

```text
docs/agents/specs/<topic>.md          # index: status, goal, decisions, links to each part
docs/agents/specs/<topic>/<part>.md   # one file per part
```

Every spec is listed in [`docs/agents/specs.md`](docs/agents/specs.md), the permanent specs index. Add an entry there when you create a spec, and remove it when the spec is removed.

## Commit Attribution

Commit co-author trailers follow arcanum's resolved `git.omit_model_coauthor` and `git.remove_coauthors` config (check them with `/arcanum-check-config`); this overrides Claude Code's own attribution reminder for every commit, including ones written by hand.
