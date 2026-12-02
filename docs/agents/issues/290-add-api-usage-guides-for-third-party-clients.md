# Add API usage guides for third-party clients

## Problem

Pidgey's public sending API lives at `POST /v1/messages`, and every description of it is written for people working on the codebase: the narrative contract is in `docs/agents/api/endpoints/sending.md`, the error taxonomy in `docs/agents/api/conventions/errors.md`, the SMTP failure mapping in `docs/agents/email/failures.md`, the payload rules in `docs/agents/email/message-scope.md`, and the token model in `docs/agents/api/authentication/api-tokens.md`.

A third party who wants to send mail through Pidgey has no consumer-facing entry point at all. `docs/` currently contains only `docs/agents/`: there is no `docs/README.md` and no `docs/guides/` directory. `AGENTS.md` indexes the `docs/agents/` area docs and says nothing about guides, so the index itself has no place for this material.

The consequence is visible in `docs/agents/clients.md`. Its "Scope" section declares the Admin API out of scope for the client packages — "No organization, user, API-token or SMTP-connection management: those routes are cookie-session only, and the OpenAPI document covers `/v1` only" — which means even the official client's documentation never explains how a consumer obtains the token the client requires. A reader who lands there learns that a token exists, that examples use `pdg_example…` placeholders, and nothing about acquiring one.

The gap is documentation-only. Every fact the guide must state is already decided and implemented; nothing in this issue changes the API, the backend, the client packages or the OpenAPI document.

## Current behaviour (reference)

| Location | Behaviour today |
| --- | --- |
| `docs/` | Contains only the `docs/agents/` directory. No `docs/README.md`; no `docs/guides/` directory; no `docs/guides/pidgey-api/`. |
| [AGENTS.md](https://github.com/darthjee/pidgey/blob/main/AGENTS.md) | Indexes `docs/agents/*` in a `File \| Contents` table. No guides entry. Rule 2 requires any behaviour or decision change to update the affected `docs/agents/` files in the same change set. |
| [docs/agents/api/endpoints/sending.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/api/endpoints/sending.md) | The contract of `POST /v1/messages`: Bearer token with scope `send`, success `200` with `{ status, smtp }`, 1 MiB body limit, 255-character `subject`, the `Idempotency-Key` flow with per-organization scope, 24-hour TTL and 5-minute lease, the errors table. Written as an internal contract, not as usage instructions. |
| [docs/agents/api/endpoints/openapi.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/api/endpoints/openapi.md) | `GET` and `HEAD /v1/openapi.json` are the only public `/v1` routes, served verbatim from the committed `source/openapi/v1.json`. `/v1` is additive-only; a breaking change needs a `/v2`. |
| [docs/agents/api/conventions/errors.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/api/conventions/errors.md) | The shared error envelope (`error.code`, `error.message`, optional `error.details` and `error.smtp`, plus `statusCode` and `timestamp`), the category codes and the registry of specific codes. |
| [docs/agents/email/failures.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/email/failures.md) | The full failure table: every `SMTP_*` code with its HTTP status (`409`, `502`, `503`, `504`), the fixed `error.message` strings, the `SMTP_AUTH_FAILED` and `SMTP_REJECTED` variants, and the port/encryption hints. |
| [docs/agents/email/message-scope.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/email/message-scope.md) | The v1 payload fields `to`, `subject`, `text`, `html`; the `multipart/alternative` rule when both bodies are given; ASCII-only addresses; the 255-character `subject` cap and the control-character rule. |
| [docs/agents/api/authentication/api-tokens.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/api/authentication/api-tokens.md) | Token format (CSPRNG, at least 32 bytes, non-secret `pdg_` prefix, SHA-256 at rest), the single v1 scope `send`, the checks applied on `/v1`, and the disjoint-credentials rule between the cookie session and the Bearer token. |
| [docs/agents/api/endpoints/pidgey-admin/api-tokens.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/api/endpoints/pidgey-admin/api-tokens.md) | `GET /api-tokens.json` (`200`), `POST /api-tokens.json` (`201`, plain `token` returned once), `DELETE /api-tokens/:id.json` (`204`, idempotent, no un-revoke). Cookie session only; a Bearer token never authenticates them. |
| [docs/agents/api/endpoints/auth/session.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/api/endpoints/auth/session.md) | `POST /auth/login.json` takes `{ username, password }`, answers `201` with the shared `user` payload and sets the `access_token` cookie. Login is by `username` only. |
| [docs/agents/clients.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/clients.md) | Describes the two client packages and their stack, then declares the Admin API and future message fields out of scope. Consumer-facing token acquisition is documented nowhere. |
| [docs/agents/specs.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs.md) | The index of the `docs/agents/` area docs. It indexes no consumer-facing material, so a guides entry does not belong here. |

## Proposal

Add a consumer-facing guide tree under `docs/guides/`, with the hub at `docs/guides/pidgey-api/README.md` and the parts beside it, plus the two index entries the repository's conventions require.

```text
docs/
├── README.md                       # new: index of docs/ (guides only, for now)
└── guides/
    └── pidgey-api/
        ├── README.md               # hub: what the API is, minimum version, ToC, the shortest path
        ├── authentication.md       # obtain a token, send it, revoke it
        ├── sending-a-message.md    # POST /v1/messages: request, success, sizes
        ├── idempotency.md          # Idempotency-Key, replay, 422, 409
        ├── errors.md               # envelope, statuses, SMTP_* codes, what to do
        ├── building-a-client.md    # recommended retry policy, keys, timeouts, secrets
        └── limits-and-compatibility.md  # limits, no rate limit, additive-only /v1
```

### Semantics

1. `README.md` is the hub. It opens with a human title in Title Case, a `**Minimum version:**` line, a 2–4 line intro (what the API is, who the guide is for, what problem it solves), a `## Table of Contents` where every entry has a link and a single phrase saying what it resolves, then `## Prerequisites`, and closes with a `## Limitations` section. It carries no example that is not also reproduced in a part. It has a short `## Before you build your own client` section naming the official packages — `pidgey-client` (Node.js library) and `pidgey-cli` (command line) — with links to their npm pages, one line each, and stating that this guide is for anyone writing a client in another language or wanting to understand the wire protocol. It does not repeat the packages' own option reference.
2. `authentication.md` documents the whole credential path, because the token cannot be obtained with a token. It states the disjoint-credentials rule as a table (`Surface | Credential | Wrong credential presented`), gives `POST /auth/login.json` with `{ "username": "bob", "password": "s3cretpass" }` answering `201` and setting the `access_token` cookie, gives `POST /api-tokens.json` with `{ "name": "Shop backend", "scopes": ["send"] }` answering `201` with `apiToken.token` set to the plain token, and records that the plain token is returned exactly once, is never listed again, is never stored or logged, and cannot be recovered — a lost token is revoked and replaced. It also documents `DELETE /api-tokens/:id.json` (`204`, idempotent, row kept, no un-revoke) and the `Authorization: Bearer <token>` header, including that an `access_token` cookie is ignored on `/v1` and that a Bearer header is ignored on the admin routes.
3. `sending-a-message.md` documents `POST /v1/messages` as the single sending operation: the four request fields with their required flags, the success shape `{ "status": "sent", "smtp": { "code": 250, "message": "..." } }` at `200`, the request headers (`Authorization`, `Content-Type: application/json`, `Accept: application/json`, `Idempotency-Key`), the absence of `Origin` for server callers, the 1 MiB body limit, the 255-character `subject` limit, the rule that an empty-string `text` or `html` counts as not sent, the `multipart/alternative` behaviour when both are given, and the fact that `From:` comes from the active SMTP connection rather than from the request.
4. `idempotency.md` documents the header as the caller's duplicate guard: format (1–255 printable ASCII), per-organization scope rather than per-token, 24-hour TTL, 5-minute in-flight lease, the `Idempotent-Replayed: true` response header on a replay, the verbatim replay of the stored status and body, `422 IDEMPOTENCY_KEY_REUSED` for the same key with a different payload, `409 IDEMPOTENCY_KEY_IN_USE` for a request still in flight, and the distinction between outcomes that are stored (`200`, `504 SMTP_TIMEOUT`, `502 SMTP_PROTOCOL_ERROR`, a post-transaction `500`) and outcomes that release the key so a retry really sends. It states the limit of the mechanism: it removes duplicates between the caller and Pidgey only, because SMTP itself has no idempotency.
5. `errors.md` documents the envelope field by field with a real body, then three tables: the statuses of `POST /v1/messages` with the condition and the answer (`401 UNAUTHORIZED` uniform for missing, malformed, unknown and revoked tokens and for an organization with no approved user; `403 FORBIDDEN` for a missing `send` scope and for a cross-site request; `400 BAD_REQUEST` for malformed JSON; `413 HTTP_413` over 1 MiB; `415 HTTP_415` for a wrong `Content-Type`; `400 VALIDATION_FAILED` with `details`; the `409` connection codes; `502`/`503`/`504` with `SMTP_*` codes; `500 INTERNAL_ERROR`); the `SMTP_*` codes with their status, fixed message and whether delivery is ambiguous; and a `Status | Meaning | What to do` table that tells the implementer which cases to retry and which to surface to a human.
6. `building-a-client.md` turns the per-status guidance of `errors.md` into one recommended client behaviour, matching the policy `pidgey-client` already ships so the official and third-party clients behave alike:
   - one `Idempotency-Key` per logical send (a UUID is enough), reused unchanged on every retry of that send and never reused for a different message;
   - decide by `error.code`, not by HTTP status alone: `502` mixes a transient failure (`SMTP_CONNECTION_FAILED`) with permanent ones (`SMTP_REJECTED`, `SMTP_AUTH_FAILED`, `SMTP_TLS_FAILED`);
   - final, never retried: every `400`, `401`, `403`, `409` (including `IDEMPOTENCY_KEY_IN_USE`), `413`, `415`, `422`, `500` and 3xx, plus `SMTP_REJECTED`, `SMTP_AUTH_FAILED`, `SMTP_TLS_FAILED` and `SMTP_PROTOCOL_ERROR` (the last one because it may happen after `DATA`);
   - retried: `SMTP_CONNECTION_FAILED`, `SMTP_TEMPORARY_FAILURE`, and a network failure where the request certainly did not reach Pidgey;
   - ambiguous outcomes (a network failure or client timeout after the request may have reached Pidgey, `504 SMTP_TIMEOUT`) are retried only when the caller opts in, and only with the same key. A retry after a stored `504` gets the stored `504` replayed, not a re-send, because SMTP itself has no idempotency. The safe default is not to retry them;
   - exponential backoff `min(base * 2^(n-1), 8000)` ms before retry *n* (the official client uses base 500 ms and at most 3 attempts), no jitter required; `/v1` sends no `Retry-After`;
   - a generous per-attempt timeout (the official client uses 30 s), because cutting a slow SMTP send short turns it into an ambiguous outcome; callers bound the whole call themselves if they need a deadline;
   - never follow a 3xx on `POST /v1/messages`: it would replay the request elsewhere and send the token to another host;
   - the token is read from a secret store or environment variable (examples use `$PIDGEY_TOKEN`), never logged, never placed in a URL.
   It closes with a `| Scenario | Option |` table (fire-and-forget notification, must-not-duplicate send, must-not-lose send).
7. `limits-and-compatibility.md` states what a client author must design around: 1 MiB request body, 255-character `subject`, no cap on `text`/`html` beyond the body limit, ASCII-only addresses (no `SMTPUTF8`, no IDN domain), a single recipient, no `cc`/`bcc`/`reply_to`/`from` override/attachments/templates, no rate limit on `/v1` in v1 (the only `429 TOO_MANY_REQUESTS` in the system belongs to the SMTP connection test email), no CORS for untrusted browser origins, and `/v1` being additive-only with a breaking change requiring a `/v2` and a new major line of the clients.

### Writing rules for every file in the tree

1. English, no frontmatter, first character of the file is `#`.
2. Fixed anatomy: human title in Title Case, 2–4 line intro, `## Prerequisites`, `## Quick Start`, one `##` per operational concept, `## Quick reference`, `## Limitations`, and the footer `[← Back to the index](./README.md)`.
3. Every code fence declares a real language (`bash`, `json`, `text`) and the content is copyable without editing: no `...` inside a main example.
4. Every example carries its expected output directly below the fence — the JSON body for a success, the envelope for a failure. An example without an expected result is not acceptable.
5. Every public option, field, header and status appears as a table row. The request fields use `| Field | Type | Required | Notes |`; the statuses use `| Status | Code | Meaning | What to do |`.
6. Where the guide presents more than one way to do something (the admin UI versus the cookie-session endpoints for creating a token; retrying versus not retrying a given code), it closes with a `| Scenario | Option |` table. Listing alternatives without choosing is not acceptable.
7. Compatibility is stated as a capability, not as a release number: `/v1/openapi.json` requires a Pidgey that serves that route, `Idempotency-Key` deduplication requires a Pidgey that honours the header, and a Pidgey predating the header ignores it. The hub's `**Minimum version:**` line names the capability floor for this reason.
8. One anti-pattern per critical section, in a single line, prefixed with a bold `**Do not:**`.
9. Links between files of the tree are relative, with a named anchor when the target is a section: `[Idempotency](./idempotency.md#replaying-a-stored-answer)`. No `github.com/.../blob/main/...` link inside the guides.
10. Guide examples use placeholder tokens (`pdg_example…`) and `example.com` hosts only, matching the rule already stated in `docs/agents/clients.md`.
11. The guides are self-contained for a consumer. They do not link into `docs/agents/`, which is internal, and they do not repeat implementation detail that a consumer cannot act on. Where a server-side detail matters to a consumer (a `409` that must be fixed in the admin UI), the guide names the action, not the code path.
12. Authentication over plain HTTP is not presented as an option: the token travels in a header, so the guide states HTTPS as the requirement and never shows an `http://` example other than `127.0.0.1`/`localhost` for local development.

### Registration in the repository

1. New `docs/README.md` with a `File | Contents` table listing the hub and each part, one line each.
2. A new row in the `Documentation` table of `AGENTS.md` pointing at the hub, following the existing `| [Name](path) | Contents |` shape.
3. No change to `docs/agents/specs.md`: it indexes the area docs of `docs/agents/`, and the guides are not one.
4. No change to the API, the backend, the OpenAPI document, `clients/nodejs/` or `clients/cli/`.

## Expected

- `docs/guides/pidgey-api/` exists with the seven files above, each following the fixed anatomy and the writing rules.
- A reader who has never seen Pidgey can register or log in, create a `send` token, send one message with `curl`, read the success body, and correctly interpret a `409 NO_SMTP_CONNECTION` and a `502 SMTP_REJECTED`, using only the guide tree.
- Every `curl` example in the tree has been executed against a running Pidgey and its real output pasted under the fence.
- Every field, header, status and code of `POST /v1/messages` documented in `docs/agents/api/endpoints/sending.md` and `docs/agents/email/failures.md` appears in the guides or is deliberately excluded with a stated reason.
- The guides state the four limits an integrator must design around (1 MiB body, 255-character `subject`, ASCII-only addresses, single recipient) and the absence of a rate limit and of CORS for untrusted origins.
- `docs/README.md` and the `AGENTS.md` Documentation table are updated in the same change set as the guides.
- `AGENTS.md` rule 2 also covers the guides, so a future change to the public `/v1` surface or the credential path cannot land without updating them.
- A reader can implement a retrying client from `building-a-client.md` alone, and its policy matches the one `pidgey-client` ships.
- No file under `docs/agents/` is duplicated by a guide: where the two could drift, the guide states the consumer-facing rule and the internal doc keeps the implementation description.

## Design decisions

| Decision | Choice | Rationale |
| --- | --- | --- |
| Hub location | `docs/guides/pidgey-api/README.md`, parts in the same folder | Pinned by the issue body. The repository has no other guide convention to follow; a folder per product with a `README.md` hub renders on GitHub and leaves room for a second product guide beside it. |
| Official clients | Named in the hub with npm links, not documented | A reader who only needs to send mail from Node.js or a shell should use them; the guide exists for everyone else. Duplicating their options would drift from `docs/agents/clients/`. |
| Retry guidance | A dedicated `building-a-client.md`, aligned with `pidgey-client`'s policy | The issue's audience is "anyone implementing their own client". A per-status table does not tell them how to combine keys, retries, backoff and ambiguity; the official client already settled those rules, so the guide publishes them rather than inventing new ones. |
| Rejected alternative: render the OpenAPI document (Redoc/Swagger UI) | Not done | The repository has no docs build or hosting, and the OpenAPI document cannot carry the token-acquisition path, the idempotency semantics or the retry guidance. The guide links `GET /v1/openapi.json` for generated types instead. |
| Rejected alternative: expand the client packages' READMEs | Not done | Language-specific; leaves authors of other clients with nothing. |
| Keeping guides in sync | Extend `AGENTS.md` rule 2 to `docs/guides/` | Without it, nothing forces a `/v1` change to update the consumer docs, and they would drift silently. |
| Surface covered | The public sending API plus the credential path only | The issue asks for "anyone using pidgey wanting to implement their own client". A client needs the token, and the token cannot be obtained with the token. |
| Admin and auth coverage depth | Enough to obtain and revoke a token, nothing more | Documenting organization, user or SMTP management would turn a usage guide into a second admin reference that drifts from `docs/agents/`. |
| Token acquisition path | Both: the admin UI and the cookie-session endpoints | The endpoints are the only reproducible path for an automated setup, and the UI is what most readers will use. A `Scenario | Option` table closes the choice. |
| Example form | `curl` with real request and real response, plus field and code tables | The reader implements in any language; a language-specific skeleton would date and would bias the search. |
| Contract discovery | Documented as `GET /v1/openapi.json`, public, no token | It is the machine-readable contract and the correct source for generated types; a client author who does not know it exists will transcribe the tables by hand. |
| Minimal version marker | Capability floor, not a release number | The docs record no backend release that introduced `POST /v1/messages`, the `Idempotency-Key` header or `/v1/openapi.json`, and `info.version` of the document is explicitly the contract version (`1.0.0`), never the Pidgey release. Inventing a release number would be worse than naming the capability. |
| Language and format | English, Markdown, no frontmatter, Title Case titles | `AGENTS.md` and every area doc are English; the repository has no frontmatter anywhere. |
| Scope of edits | Guides plus `docs/README.md` plus the `AGENTS.md` Documentation table | `AGENTS.md` rule 2 requires the affected docs to move in the same change set; an index that does not list the new tree is the drift the rule exists to prevent. |

### Edge cases (pinned)

- A reader who has an `access_token` cookie but no token: `authentication.md` states that the cookie is ignored on `/v1` and that a `401` follows, so the failure is not mistaken for a bug in the request body.
- An organization whose only user is `pending`: `authentication.md` states that the token is created normally but refused on `/v1` with the same uniform `401` as a revoked token, and that approving the user makes the same token work again.
- A lost plain token: stated as unrecoverable. Revoke and create a new one. The revoked row stays in `GET /api-tokens.json` with `revokedAt` set, so the list is not evidence that a token is usable.
- Revoking an already revoked token: `204`, idempotent, original `revoked_at` kept. The guide states that the answer is not an error.
- An empty-string `text` or `html`: counts as not sent. When neither is present the answer is `400 VALIDATION_FAILED` with the detail `text or html is required`. The guide states this explicitly because an empty string is the intuitive way to "send only HTML".
- A body over 1 MiB: `413 HTTP_413`, answered before validation. The guide places it before `400 VALIDATION_FAILED` in the status table so a reader does not hunt for a field error that will never come.
- `subject` of exactly 255 characters accepted, 256 rejected: shown as two adjacent examples.
- A `504 SMTP_TIMEOUT` or `502 SMTP_PROTOCOL_ERROR`: delivery is genuinely unknown. The guide states that both are ambiguous, that `error.smtp` is absent for a timeout and present for a protocol error, and that a stored idempotency key replays such a result rather than re-sending.
- A replay after the active SMTP connection was deleted: the stored answer is still replayed. The guide notes it so an implementer does not treat the replay as proof that the connection still exists.
- `GET /v1/openapi.json` with an invalid Bearer header: served normally, `200`. Credentials are ignored there, and the guide says so, because the counter-intuitive answer otherwise looks like an auth bypass.
- A network failure with no response: the guide states that the client cannot know whether the message was sent, and that retrying with the same `Idempotency-Key` is duplicate-free while the key is stored.
- Two tokens of the same organization sending with the same `Idempotency-Key`: keys are per organization, so the second request is a replay (or `422`). `idempotency.md` states it so a client author does not assume per-token isolation.
- Rate limiting: the guide states that `/v1` has none in v1, and that the `429 TOO_MANY_REQUESTS` in the taxonomy belongs to the SMTP connection test email, not to sending.

## Implementation notes

- Seven new files plus `docs/README.md`; in `AGENTS.md`, one table row, the "documentation entry point" sentence and rule 2. Nothing else moves.
- The guides are the first consumer-facing documentation in the repository, so `docs/README.md` is created here with a single table. It should be structured so a second product guide under `docs/guides/` needs only a new row.
- `AGENTS.md` already points to `docs/agents/` as the single documentation entry point ("All project documentation lives under `docs/agents/`"). That sentence becomes inaccurate once `docs/guides/` exists, so it is adjusted in the same change set: the area docs stay the entry point for work on the codebase, and the guides are named as the entry point for consumers.
- The `Minimum version:` line on the hub is the only place in the tree allowed to make a claim about versioning. The parts state compatibility behaviour (`/v1` is additive-only, a breaking change needs a `/v2`) without naming a release.
- Duplication risk is highest between `errors.md` and `docs/agents/email/failures.md`. The guide keeps the fixed messages (they are API contract, asserted by tests) and the retry guidance, and leaves the classification rules, the step precedence and the sanitization rules to the internal doc.
- The `401` uniformity is the single most important fact for an implementer: the four conditions produce one status, one code and one message. If the guide states the conditions in a list without stating that they are indistinguishable, a reader will build logging around a distinction that does not exist.
- Rule 2 of `AGENTS.md` becomes: when a change alters behaviour or a decision, update the affected docs in `docs/agents/` in the same change set as the code, and, when it alters the public `/v1` surface or the token-acquisition path, the affected files of `docs/guides/pidgey-api/` too.
- `building-a-client.md` must be checked against `docs/agents/clients/nodejs.md` ("Retry policy") when written; if the two disagree, the shipped client's behaviour wins and the guide follows it.
- The guides use no relative link into `docs/agents/`. If a future change needs one, the link is from the hub only, with a note that the target is internal.
- Markdown rendering: the `README.md` of the folder is the hub, so the parts' back-link footer is `[← Back to the index](./README.md)` rather than `../how-to-use-<app>.md`.
- The issue's original title ("Add APi docs guides") contains a typo and no subject. The rewritten title names the deliverable and its audience.
- `docs/guides/` is not part of any CI job today: there is no docs build and no link checker documented in the repository. Verification is therefore manual and is listed below.

## Testing

Documentation has no automated suite in this repository, so the verification is explicit and reproducible.

Live execution is **required**, not best effort: the implementer must bring up the compose stack (with Mailpit) and paste real responses. Outputs derived from specs or tables alone are not acceptable; if the stack cannot be brought up, the work is blocked rather than shipped with unexecuted examples.

1. Link integrity: every relative link in the seven files resolves on disk; every anchor is spelled as the target heading renders (`#replaying-a-stored-answer` for `## Replaying a stored answer`).
2. Contract completeness: walk `docs/agents/api/endpoints/sending.md` and `docs/agents/email/failures.md` top to bottom and tick each field, header, status and code against the guides. Every element is either present or listed as deliberately excluded.
3. Example execution against a real stack: bring up the compose stack, seed an organization with an approved user and an active SMTP connection, then run each `curl` in order — `POST /auth/login.json`, `POST /api-tokens.json`, `POST /v1/messages`, the replay with the same `Idempotency-Key`, the replay with a modified payload, `GET /v1/openapi.json` — and paste the real responses. A documentation-only stack without Mailpit cannot produce the `200` body.
4. Failure execution: at least `409 NO_SMTP_CONNECTION` (organization without an active connection), `401 UNAUTHORIZED` (revoked token), `422 IDEMPOTENCY_KEY_REUSED` and `400 VALIDATION_FAILED` (missing `text` and `html`) must be produced and pasted, not written from the tables.
5. Fresh-reader test: hand the tree to someone who has never seen Pidgey and have them send one message and interpret one `502 SMTP_REJECTED`. Anything they had to ask about becomes a `## Limitations` line or a missing prerequisite.
6. Index check: `docs/README.md` lists all seven files, and the `AGENTS.md` Documentation row links to the hub path that exists.

## Context

- Issue #290, "Add APi docs guides", opened by `darthjee` on 2026-12-02, label `Writting`, state `open`, status Backlog, no comments. Body: "We need to add , in `docs/guides/pidgey-api/README.md` (split into `docs/guides/pidgey-api/*.md`) the docs needed for anyone using pidgey wanting to implement their own client".
- Repository: https://github.com/darthjee/pidgey — an email-delivery service in plain PHP, with an SMTP connection per organization, a JSON API authenticated by scoped tokens, and a React admin UI.
- Affected area: `docs/` only. The sending surface is `POST /v1/messages`; the credential surface is `POST /auth/login.json` and `/api-tokens*.json`.
- Reference docs read for this issue: `docs/agents/api/endpoints/sending.md`, `docs/agents/api/endpoints/openapi.md`, `docs/agents/api/conventions/errors.md`, `docs/agents/api/endpoints/pidgey-admin/api-tokens.md`, `docs/agents/api/authentication/api-tokens.md`, `docs/agents/api/endpoints/auth/session.md`, `docs/agents/email/failures.md`, `docs/agents/email/message-scope.md`, `docs/agents/clients.md`, `docs/agents/specs.md`, `AGENTS.md`.
- The OpenAPI document itself is the committed file `source/openapi/v1.json`, served verbatim at `GET /v1/openapi.json`; it is the correct input for generating a client's types and is the one artifact a client author should read before the tables.
