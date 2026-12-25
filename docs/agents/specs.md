# Pidgey Docs

This file indexes Pidgey's documentation. The docs describe the system as built and are
updated in the same change set as the code. This hub also indexes the specs of features not
built yet, in the [Specs](#specs) table; a spec is removed once the as-built docs cover it.

## Index

| Doc | Purpose |
| --- | --- |
| [overview](overview.md) | What Pidgey is and is not, goals, component map, terminology. |
| [architecture](architecture.md) | Repository layout, backend structure, database access, dependency policy. |
| [persistence](persistence.md) | Runtime database connection, transactions, schema migrations, entities, repositories and their tests. |
| [request-handler](request-handler.md) | How HTTP requests flow through the backend: Apache rewrite, front controller, request/response, routing, request handlers, middlewares. |
| [docker](docker.md) | Image layers, docker-compose services, volumes, Makefile targets. |
| [organizations](organizations.md) | Organizations, users, bootstrap flow, organization scope, data model. |
| [email](email.md) | SMTP connections, synchronous send flow, message scope, failure handling. |
| [api](api.md) | JSON API v1 surface, token authentication and scopes, conventions. |
| [frontend](frontend.md) | React admin UI stack, layout, client layer, screens, build. |
| [clients](clients.md) | Client libraries under `clients/`: the `pidgey-client` Node.js package and the `pidgey-cli` command, their checks, the pack smoke test, CI job and npm releases. |
| [contributing](contributing.md) | Commit, PR and code-organization rules, plus testing, linting and definition of done in [contributing/testing.md](contributing/testing.md). |
| [deployment](deployment.md) | The production deployment as implemented: pipeline, variables, server, operations, known gaps. |

## Specs

Features not built yet. Each spec is temporary: it is removed, with its row, once the as-built
docs of its area cover it.

| Spec | Status | Purpose |
| --- | --- | --- |
| [python-client](specs/python-client.md) | — | Python library for `POST /v1/messages` with an optional Django email backend, published on PyPI (epic #271). Library core, retries, Django backend, integration tests, release scripts, changelog, smoke check, CircleCI release jobs and the backend's shared client cache and token hygiene (#363) built ([clients/python.md](clients/python.md)); not released yet (the release jobs have never run; first release #355); no decision is pending. |
| [integrations](specs/integrations.md) | — | Integrations grouping SMTP connections, linked to API tokens; token-scoped send resolution (epic #311). Slices S1 (schema and backfill), S2 (integration links on API token creation), S3 (token-scoped send resolution), S4 (integration management API and screens), S5 (the request selector, the optional `integration` body field) and S6 (the contract migrations) are built. |
| [release-script](specs/release-script.md) | Implementing | Flag-based `scripts/release.sh` script automating branch/bump/push, PR open/monitor/merge, and tagging (epic #378); built, not yet folded into the runbooks (#381). |

## Conventions

- Undecided items are marked explicitly as **Pending decision**.
- English only.
- When a new area is added, index it in the table above.
- Each area is a hub `docs/agents/<area>.md` indexing its detail files under `docs/agents/<area>/`.

## Pipeline specs

A pipeline spec is created by the issue pipeline and is identified by an `Origin` hub field. It follows the lifecycle below instead of the general one. Standalone specs ignore this section.

### Hub fields

A pipeline hub carries its fields as a bullet list directly under its H1 title, with this exact line syntax:

```markdown
- **Status:** <value>
- **Origin:** #N
- **Folded by:** #N
```

- A hub is a pipeline spec when it declares `- **Origin:** #N`. Any other hub is a standalone spec, keeps whatever status form it uses, and is not rewritten.
- `Origin` and `Folded by` are required on pipeline hubs and absent on standalone hubs.
- `Origin` names the issue the spec came from. `Folded by` names the fold issue. It is required from generation onward, because the first split creates the fold issue, so its number is known when the hub is written.
- `Origin` and `Folded by` take a bare `#N` in the same repository. URLs and cross-repository references (`owner/repo#N`) are invalid.
- The field lines are not a section.

### Fold map

Every pipeline hub carries a `## Fold map` section: a two-column table that says where each piece of the spec goes when the spec is folded.

```markdown
| Part / section | Destination |
| --- | --- |
| hub: Goal, Scope | `drop` |
| `part.md` | `docs/agents/<file>.md` |
| `other.md`: Section, Section | `docs/agents/<file>.md` (note) and `docs/agents/<other>.md` |
| `other.md`: Section | `drop` (reason) |
```

- **Row labels** take three forms: `` `part.md` `` (the whole part), `` `part.md`: Section, Section `` (a part mapped by section), and `hub: Section, Section` (hub sections). When a part is mapped by section, every one of its `##` sections appears in some row. A single-file hub has no `## Parts` and uses only `hub:` rows.
- **Coverage**: every part listed under `## Parts` has a row, and so does every `##` section of the hub except `## Parts` and `## Fold map`. The map itself is never folded.
- **Destination cells** are either `drop`, optionally followed by a parenthesised reason, or one or more backticked paths joined by ` and `, each optionally followed by a parenthesised note. `drop` never appears alongside a path.
- **Paths** start with `docs/agents/` and contain no `..`. A path that does not exist yet is allowed, and the fold creates it.
- The generation issue starts the map, enhancement issues refine it, and the fold only carries it out.

### Lifecycle

A pipeline spec follows the lifecycle of the issue it came from. It is a pipeline artifact, not a permanent document.

| Phase | Actor | Effect on `docs/agents/specs/` |
| --- | --- | --- |
| Split | issue split | Creates the generation and fold issues; the hub does not exist yet |
| Generation issue | implementation agent | Creates the hub and parts, and adds the row to this index |
| Enhancement issues | implementation agent | Refine the spec |
| Implementation issues | planning and fix agents | Read the hub as the technical source of truth |
| Fold issue | implementation agent | Writes the durable content into `docs/agents` per the Fold map, removes the spec files, and removes the spec's row from this index |

The fold issue is the one named by `Folded by`, and the fold ends the lifecycle:

- It can run once the hub's `Status` is `Ready` or `Implementing`, never `Drafting`, and only after its `spec_fold_check` preflight passes.
- It writes the destinations from the Fold map first, each section that received content ending with a provenance footer (``> Folded from spec `<hub path>` by #<fold issue>.``).
- It then removes the spec files and this index row, last, in the same PR.
- It never edits closed or historical issues: their pointers keep naming the removed hub, and the footer tells the resolver where the content went.

### Status

A pipeline hub's `Status` uses a fixed vocabulary:

- `Drafting`: at least one enhancement issue is open. The generation issue sets it.
- `Ready`: every enhancement issue is closed, so the implementation issues can be created. The enhancement issue that closes last sets it.
- `Implementing`: the implementation issues exist. The issue that creates them sets it.

Rules:

- There is no final status, because the fold removes the spec.
- Status can move backwards: opening a new enhancement issue moves `Ready` or `Implementing` back to `Drafting`.
- The issue that moves the phase updates the hub's `Status` and the Status column of the spec's row in this index, in the same PR.
- A spec can be folded from `Ready` or `Implementing`, never from `Drafting`.
- The index has no kind column: its Status column holds one of these words for pipeline specs and free text for standalone specs.
