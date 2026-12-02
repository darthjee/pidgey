# Issue: Add a usage guide for the pidgey-client Node.js library

## Description

Issue #290 added a consumer-facing guide for the `/v1` API under `docs/guides/pidgey-api/`. This issue adds the same kind of guide for the official Node.js library, `pidgey-client`, at `docs/guides/pidgey-nodejs/README.md`: a hub plus five parts explaining how to install the package, authenticate, send a message, use idempotency keys, interpret `PidgeyError` and understand its compatibility guarantees. Documentation only; no library behaviour changes.

### Context

- Predecessor: issue #290, closed by commit `df264309`, which created `docs/guides/pidgey-api/` (hub plus six parts), `docs/README.md`, and the registration of the guides in `AGENTS.md`, `docs/agents/folder-structure.md` and `docs/agents/architecture/repository-layout.md`. This issue applies the same pattern to the one official client package.
- Package affected: `clients/nodejs/` — `pidgey-client` `0.1.0`, MIT, ESM only, zero runtime dependencies, Node.js 22.12 or later, published on npm. Its `CHANGELOG.md` has an empty `Unreleased` section, so npm `0.1.0` is what `main` documents.
- `pidgey-cli` is out of scope here; no separate CLI guide issue is planned for now.

## Problem

Issue #290 created the consumer-facing guide tree at `docs/guides/pidgey-api/`, with a hub and six parts covering how to obtain a token, send a message, retry safely and read every failure. That tree documents the `/v1` wire protocol for anyone writing a client in any language. It documents no client package.

The Node.js library is the one official client that exists, it is published on npm as `pidgey-client` at `0.1.0`, and it has no user-facing guide inside the repository. Its whole documented surface is `clients/nodejs/README.md`, a 9.6 KB file that is packed into the tarball and shown on the npm page. That file mixes two audiences in one place: an options table and error fields for a consumer, and a "For contributors" paragraph about `yarn generate:types` and `yarn build:types` for a maintainer.

The same subject is therefore described in three places with three different jobs, and nobody is designated as authoritative:

- `clients/nodejs/README.md` — published, consumer-facing, mixes consumer and contributor content.
- `docs/agents/clients/nodejs.md` — 33 KB of as-built internal documentation, written for someone working on the code.
- `docs/guides/pidgey-api/building-a-client.md` — the normative retry policy, stated once for all languages.

Issue #290 made this worse in one specific spot. The hub at `docs/guides/pidgey-api/README.md` answers "before you build your own client" with a table of the two official packages and this sentence: "The options of the packages are documented on their npm pages." A consumer who follows the API guide is therefore sent off-site to an npm page to learn the library's options, while the authoritative retry policy sits in `building-a-client.md` one link away.

The gap is documentation-only. The library's behaviour, options, defaults, error fields and retry policy are all decided and implemented; nothing in this issue changes them.

### Current behaviour (reference)

| Location | Behaviour today |
| --- | --- |
| [docs/guides/](https://github.com/darthjee/pidgey/blob/main/docs/guides) | Contains exactly one directory, `pidgey-api`. No `pidgey-nodejs`. |
| [docs/README.md](https://github.com/darthjee/pidgey/blob/main/docs/README.md) | The index of consumer-facing guides. A single `Guides` table with seven rows, all of them under `guides/pidgey-api/`. Its intro says "Documentation for working on the Pidgey codebase itself is kept apart and is not listed here." |
| [docs/guides/pidgey-api/README.md](https://github.com/darthjee/pidgey/blob/main/docs/guides/pidgey-api/README.md) | Hub of the API guide. Under "Before you build your own client" it lists `pidgey-client` and `pidgey-cli` and says "The options of the packages are documented on their npm pages." Also carries a `Scenario | Option` table choosing between the two packages. |
| [docs/guides/pidgey-api/building-a-client.md](https://github.com/darthjee/pidgey/blob/main/docs/guides/pidgey-api/building-a-client.md) | The normative retry policy: one key per logical send, decision by `error.code`, the retry/no-retry table, the `min(base * 2^(n-1), 8000)` backoff, 3 attempts, 30 s per attempt. States "It is the policy the official `pidgey-client` library ships, so your client and the official one behave alike." |
| [clients/nodejs/README.md](https://github.com/darthjee/pidgey/blob/main/clients/nodejs/README.md) | The full consumer surface today: usage, options table, cleartext transport, errors, client-local codes, `possiblySent`, retries, abort and timeout, connections, TypeScript. Also a "For contributors" paragraph. Packed into the tarball, so every npm reader sees `yarn generate:types` and `yarn build:types`. |
| [clients/nodejs/package.json](https://github.com/darthjee/pidgey/blob/main/clients/nodejs/package.json) | `name: pidgey-client`, `version: 0.1.0`, `type: module`, `license: MIT`, `engines.node: >=22.12.0`, `files: ["lib/", "dist/"]`, `exports` mapping `.` to `{ types: ./dist/lib/index.d.ts, default: ./lib/index.js }`. No runtime dependency; devDependencies only. |
| [clients/nodejs/pack-files.txt](https://github.com/darthjee/pidgey/blob/main/clients/nodejs/pack-files.txt) | The committed expected file list of the tarball: `README.md`, nine `dist/**` declarations and eight `lib/**` modules, plus `package.json`. `README.md` is a published file. |
| [clients/nodejs/lib/index.js](https://github.com/darthjee/pidgey/blob/main/clients/nodejs/lib/index.js) | Exports exactly three names: `PidgeyClient`, `PidgeyError` and `VERSION`. |
| [clients/nodejs/lib/PidgeyError.js](https://github.com/darthjee/pidgey/blob/main/clients/nodejs/lib/PidgeyError.js) | `code`, `message`, `statusCode`, `details`, `smtp` and `possiblySent` are enumerable; optional fields are set only when given. `body` and `bodyTruncated` are installed with `Object.defineProperty` as non-enumerable, read-only, and only when a response text was read. |
| [clients/nodejs/lib/retry.js](https://github.com/darthjee/pidgey/blob/main/clients/nodejs/lib/retry.js) | The retry decision: a `NEVER_RETRIED` set, a `TRANSIENT` set, `SMTP_TIMEOUT` handled separately, an unknown `SMTP_*` code retried only on `503`/`504`, and `backoffDelay` computing `Math.min(retryDelayMs * 2 ** (retry - 1), MAX_BACKOFF_MS)` with `MAX_BACKOFF_MS = 8000`. Not exported from the package. |
| [docs/agents/clients/nodejs.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/clients/nodejs.md) | The as-built internal documentation: modules, options, `send`, retry policy, `PidgeyError`, failure classification, types, specs layout, scripts, pack check, pack smoke test, commands, CI. Written for maintainers. |
| [docs/agents/clients.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/clients.md) | The stack, Node.js version, scope, releases and supply chain of both packages. Its Scope section declares the Admin API out of scope and points at the packages' npm pages for options. |
| [AGENTS.md](https://github.com/darthjee/pidgey/blob/main/AGENTS.md) | The Documentation table has one row for the guides: `[Pidgey API guide](docs/guides/pidgey-api/README.md)`. Rule 2 requires updating "the affected files of `docs/guides/pidgey-api/`" when a change touches the public `/v1` surface or the token-acquisition path. |
| [docs/agents/folder-structure.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/folder-structure.md) | Describes `docs/README.md, docs/guides/` as the consumer-facing documentation, "one folder per guide", naming only `guides/pidgey-api/`. |

## Expected Behavior

- `docs/guides/pidgey-nodejs/` exists with the six files above, each following the anatomy the `pidgey-api` parts follow.
- A reader with Node.js 22.12, a `send` token and no prior knowledge of Pidgey can install the package, send a message, read the result and interpret a `PidgeyError` using only this tree.
- Every JavaScript snippet in the tree reads the token from `process.env.PIDGEY_TOKEN`, uses the placeholder `https://pidgey.example.com` as `baseUrl`, runs on Node.js 22.12 with only that `baseUrl` substituted, and its real output appears under the fence.
- Every option and every field of `PidgeyError` has its default and rule stated exactly once, in its owning page. The hub's `Quick reference` may name each option again with a one-phrase purpose and a link, never with a default or a rule.
- `errors.md` contains no per-code retry table; its category-level statement agrees with `pidgey-api/building-a-client.md` and `lib/retry.js`, checked side by side.
- `clients/nodejs/README.md` is a pointer of at most about 40 lines, and `pack-files.txt` is unchanged.
- `docs/README.md`, `AGENTS.md`, `docs/agents/folder-structure.md` and `docs/agents/architecture/repository-layout.md` are updated in the same change set as the guides.
- `pidgey-cli` is not named in any file of the new tree.
- No page of the new tree re-documents a wire-level rule that `pidgey-api/` already owns; each such rule is a link.

## Solution

### Proposal

Add a second guide tree under `docs/guides/pidgey-nodejs/`, with the hub at `docs/guides/pidgey-nodejs/README.md` and its parts beside it, mirroring the file layout of `pidgey-api`.

```text
docs/
├── README.md                          # gains six rows: the nodejs hub and its five parts
└── guides/
    ├── pidgey-api/                      # unchanged, except one sentence in its hub
    │   └── ...
    └── pidgey-nodejs/
        ├── README.md                    # hub: what the library is, minimum version, ToC, install, first send
        ├── authentication.md            # the token option, the cleartext rule, keeping the token out of logs
        ├── sending.md                   # send(), the four fields, every option, the result shape
        ├── idempotency.md               # the idempotencyKey option, the generated key, replayed and retries
        ├── errors.md                    # PidgeyError fields, client-local codes, the retry behaviour, possiblySent
        └── limits-and-compatibility.md  # versioning, server and Node.js compatibility, forward compatibility
```

#### Semantics

1. `README.md` is the hub, in the shape the `pidgey-api` hub already uses: a human title in Title Case, a `**Minimum version:**` line, a 2 to 4 line intro, a `## Table of Contents` where every entry carries a link and one phrase, `## Prerequisites`, `## Quick Start`, `## Quick reference`, `## TypeScript`, `## Limitations`, and a `Scenario | Option` table. `## Quick reference` mirrors the API hub's shape: one row per option and per export (`PidgeyClient`, `PidgeyError`, `VERSION`) with a one-phrase purpose and a `Described in` link, and no defaults or rules, which stay in the owning page. `## TypeScript` is the short package-wide note moved from the npm README: declarations ship in the package, are generated from the `/v1` OpenAPI document, type `send`'s argument and result and `PidgeyError`'s `details` and `smtp`, and need no `@types` package; it keeps the TypeScript snippet. The minimum version is `pidgey-client` `0.1.0` on Node.js 22.12 or later, which is the package's own `version` and `engines.node`, not a release of the backend.
2. `README.md` `## Quick Start` is the shortest path to a sent message: `npm install pidgey-client`, a seven-line ESM snippet building the client and calling `send`, and the resolved result printed under the fence. It assumes the reader already holds a token and says, in one line with a link, that `pidgey-api/authentication.md` explains how to get one.
3. `authentication.md` documents only the client side of the credential. It states that `token` is required, that it is sent as `Authorization: Bearer <token>`, that it lives in private fields so `console.log(client)` and `JSON.stringify(client)` do not print it, and that the message of a configuration error never contains it. It documents the cleartext rule: an `http://` `baseUrl` is accepted without opt-in only for a literal loopback host (`localhost`, any `127.0.0.0/8` address, `[::1]`), and anything else needs `allowInsecureHttp: true` or the constructor throws `CLIENT_CONFIGURATION`. Obtaining and revoking a token is one link to [authentication of the API guide](../pidgey-api/authentication.md), never a copy.
4. `sending.md` documents `send(message, { signal, idempotencyKey })`: that the body carries only `to`, `subject`, `text` and `html` and that any other key is dropped; that no value is validated client-side because the API validates; that `text` or `html` is required by the API and an empty string counts as absent; the complete options table with `Required`, `Default` and `Rule` columns for all seven options; the success shape with `replayed`; and the per-attempt `timeoutMs` with an `AbortSignal` example for bounding the whole call. It closes with a short `Connections` section moved from the npm README: connections are reused through the global `fetch` dispatcher, the library manages no pool, and undici's `setGlobalDispatcher` tunes it for the whole process. The wire-level contract stays in [sending-a-message](../pidgey-api/sending-a-message.md) and is linked, not restated.
5. `idempotency.md` documents the `idempotencyKey` option: that every call sends a key, the caller's or a `crypto.randomUUID()` generated once per `send`, that a caller key must be 1 to 255 characters in `0x21`-`0x7E` with the same syntax the server accepts, and that every attempt of one call reuses the same key and body. It explains `replayed: true` as "a stored answer was replayed, nothing was sent by this call". The 24-hour TTL, the per-organization scope and the `422`/`409` idempotency codes stay in [idempotency of the API guide](../pidgey-api/idempotency.md) and are linked.
6. `errors.md` documents the `PidgeyError` surface: the six enumerable fields with what each carries, the non-enumerable `body` and `bodyTruncated` and the fact they must be read deliberately, the four client-local codes (`CLIENT_CONFIGURATION`, `NETWORK_ERROR`, `INVALID_RESPONSE`, `ABORTED`) with the note that new ones may be added and unknown codes must be tolerated, and the library's retry behaviour. The retry behaviour is stated by category and by option, not as a per-code table: transient failures are retried by default up to `maxRetries`, ambiguous failures only with `retryAmbiguous: true`, everything else never, with the backoff stated through `retryDelayMs` and its 8000 ms cap. The per-code table lives only in [building-a-client](../pidgey-api/building-a-client.md), which is linked as the normative statement, so there is one per-code table in the repository and not two.
7. `limits-and-compatibility.md` mirrors the API tree's page of the same name, from the library's side: the `0.x` versioning rule and what a consumer can count on (a new option, `PidgeyError` field or client-local code is not breaking; changing a default or a code is), the server compatibility (any Pidgey serving `POST /v1/messages`; duplicate-free retries need a Pidgey that honours `Idempotency-Key`), the Node.js floor, and forward compatibility (the success body is passed through, unknown `SMTP_*` codes follow their status, other unknown codes surface as received, and a new request field needs a client release because the body is a whitelist). The `/v1` additive-only guarantee is a link to [limits and compatibility of the API guide](../pidgey-api/limits-and-compatibility.md). The hub's `## Limitations` stays short and links here.
8. Every part closes with the footer `[← Back to the index](./README.md)`, as the `pidgey-api` parts do.
9. The five parts together cover the library's public surface and nothing else. No organization, user or SMTP-connection management, no admin routes, and no `pidgey-cli`: the command-line client is not mentioned anywhere in this tree.

#### What each part owns, and what it delegates

| Topic | Owned by | Delegated to |
| --- | --- | --- |
| The token as a library option, cleartext rule, log safety | `pidgey-nodejs/authentication.md` | Obtaining and revoking a token → `pidgey-api/authentication.md` |
| `send` fields, options table, result shape, abort and timeout | `pidgey-nodejs/sending.md` | Request body rules, size limits, headers → `pidgey-api/sending-a-message.md` |
| The `idempotencyKey` option, generated key, `replayed` | `pidgey-nodejs/idempotency.md` | TTL, per-organization scope, replay semantics → `pidgey-api/idempotency.md` |
| `PidgeyError` fields, client-local codes, retry behaviour by category and option | `pidgey-nodejs/errors.md` | Per-code retry table and cross-language rationale → `pidgey-api/building-a-client.md` |
| Versioning, server and Node.js compatibility, forward compatibility | `pidgey-nodejs/limits-and-compatibility.md` | `/v1` additive-only guarantee, API limits → `pidgey-api/limits-and-compatibility.md` |
| TypeScript declarations, exports | `pidgey-nodejs/README.md` | — |
| Connections (global `fetch` dispatcher) | `pidgey-nodejs/sending.md` | — |

#### Readme demotion

`clients/nodejs/README.md` becomes a short pointer, not a second manual:

1. Keeps: the package name, one sentence on what it does, the Node.js requirement, a minimal install and usage snippet with the expected result, the npm install command, the link to the guide, the repository link and the license. The guide link is an absolute URL (`https://github.com/darthjee/pidgey/blob/main/docs/guides/pidgey-nodejs/README.md`), because the README is rendered on npmjs.com, where a relative path into the monorepo cannot be relied on to resolve.
2. Removes: the seven-row options table, the errors table, the client-local codes table, the `possiblySent` section, the retries section, the abort and timeout section, the connections section and the TypeScript section. Each is now owned by a guide page (TypeScript by the hub, connections by `sending.md`).
3. Removes the "For contributors" paragraph. Its content is already in `docs/agents/clients/nodejs.md`, and a tarball is the wrong place for `yarn generate:types`.
4. Keeps `README.md` in `pack-files.txt`: the filename does not change, so the expected file list does not change. The shortened file ships on the next publish.

#### Registration in the repository

1. Six new rows in the `Guides` table of `docs/README.md`, one per file, each with a link and a one-line summary, in the same shape as the existing rows.
2. One new row in the `Documentation` table of `AGENTS.md`, next to the existing `[Pidgey API guide](docs/guides/pidgey-api/README.md)` row, pointing at `docs/guides/pidgey-nodejs/README.md`.
3. Rule 2 of `AGENTS.md` currently names `docs/guides/pidgey-api/` as the only guide tree to keep in sync. With a second tree, the rule is generalized to `docs/guides/`, so a change to a client option updates its own guide.
4. One sentence replaced in `docs/guides/pidgey-api/README.md`: "The options of the packages are documented on their npm pages." becomes a pointer to the new guide for the library, and the existing `Scenario | Option` table stays as the place that chooses between the packages.
5. `docs/agents/folder-structure.md` and `docs/agents/architecture/repository-layout.md` name only `guides/pidgey-api/` in their `docs/guides/` rows. Both are extended to name the second folder.
6. No change to `docs/agents/clients/nodejs.md`, to `lib/` or to `dist/`.

### Design decisions

| Decision | Choice | Rationale |
| --- | --- | --- |
| Hub location and layout | `docs/guides/pidgey-nodejs/README.md` with five parts beside it | Pinned by the issue body, and it mirrors `pidgey-api` exactly, so a reader who learned one tree already knows the other. |
| Part names | `authentication.md`, `sending.md`, `idempotency.md`, `errors.md`, `limits-and-compatibility.md` | Mirrors the API guide, so the same question is answered in the same place in both trees. |
| Scope of `authentication.md` | Client side of the token only; obtaining it is a link | The API guide already owns token acquisition and it is language-independent. A copy here would be a fourth version of the same text. |
| Relationship to `clients/nodejs/README.md` | The guide is the source of truth; the README becomes a pointer | One authoritative place. The README stays useful because it is what npm shows, and it keeps the install line and a working snippet. |
| Relationship to `docs/agents/clients/nodejs.md` | Untouched; it stays the as-built internal doc | Rule 2 of `AGENTS.md` already separates consumer docs from area docs. Moving implementation detail here would duplicate 33 KB. |
| Relationship to `pidgey-api/building-a-client.md` | The retry policy is stated there and linked from `errors.md` | It is the cross-language policy and it is what the official library ships. Restating the table in two files is the drift risk the repo's own rules warn about. |
| `pidgey-cli` | Not mentioned in the tree | Pinned by the issue: the guide covers the library. The API guide's `Scenario | Option` table remains the only place that compares the two packages. |
| Minimum version marker | `pidgey-client` `0.1.0`, Node.js 22.12 or later | Both are verifiable in `package.json` — `version` and `engines.node` — unlike a backend release number. |
| Module system in examples | ESM only, no CommonJS example | `"type": "module"` and an `exports` map. A CommonJS consumer uses `require(esm)` on Node 22.12, which the requirements line covers without a separate example. |
| Language and format | English, Markdown, no frontmatter, Title Case titles, placeholder tokens | Matches `AGENTS.md`, every area doc, and the `pdg_example…` / `example.com` rule already stated in `docs/agents/clients.md`. |
| Fifth part `limits-and-compatibility.md` | Added, mirroring the API tree | The versioning, server-compatibility and forward-compatibility facts are consumer-relevant and currently live only in the internal `docs/agents/clients.md`. Mirroring the API tree's page name keeps "the same question in the same place". A hub-only section was rejected as too long for a hub. |
| Hub `Quick reference` vs "exactly once" | Allowed as an index: name, one phrase, link | Mirrors the API hub's `Described in` table; "exactly once" applies to defaults and rules, which stay in one owning page. |
| Retry table | Not restated in `errors.md`; category-level statement plus link | One per-code table in the repository. A reader of `errors.md` still learns which errors are retried by default, which only by opt-in and which never, and the options that drive it. |
| Token in snippets | `process.env.PIDGEY_TOKEN`, never a literal | Models the safe habit, matches the env name the CLI already uses, and lets every snippet run with only the `baseUrl` substituted. |
| Guide link in the npm README | Absolute GitHub URL | The README renders on npmjs.com; a relative link into the monorepo is not reliably resolved there. |
| Version bump and changelog | None | Nothing in `lib/` or `dist/` changes. The release gate ties a version bump to a `CHANGELOG.md` heading, not a documentation edit to a bump. |

#### Edge cases (pinned)

- A reader on Node.js 20: the requirements line states 22.12 or later and the hub's `Limitations` says why — `require(esm)` is unflagged only from 22.12.
- A reader who passes an `http://` `baseUrl` on a LAN host: the constructor throws `CLIENT_CONFIGURATION`. `authentication.md` shows the `allowInsecureHttp: true` fix and states that `https://` needs nothing.
- A reader who logs the client: `console.log(client)` is safe because the token is in private fields; `errors.md` and `authentication.md` say so once each, without repeating the internals.
- A reader who reads `error.body` in a log: that field is non-enumerable on purpose, so it stays out of `JSON.stringify`; `errors.md` states that reading it is a deliberate act and that it arrives redacted and cut to 4 KiB.
- A reader who gets an unknown `code`: new client-local codes may be added in a minor release, so the page states that a handler must not enumerate the four known ones as a closed set.
- A reader who passes an already-aborted signal: the call rejects with `ABORTED` and `possiblySent: false`. `sending.md` shows the `AbortController` example and states the already-aborted case separately from the aborted-mid-flight case.
- A reader who wonders how long a call can take: the defaults allow about 91.5 s across three attempts of 30 s plus 0.5 s and 1 s of backoff. `sending.md` states the figure and shows `AbortSignal.timeout(ms)` as the way to bound the whole call.
- A reader who sees `replayed: true`: nothing was sent by that call. `idempotency.md` states it in those words and links the server-side replay rules.
- A reader whose server answers a `200` without `smtp`: the promise resolves with the body unchanged. `sending.md` states that the client does not require fields the API does not promise.
- A reader on a Pidgey that predates `Idempotency-Key`: the header is ignored, sending still works, but a retried attempt may deliver twice. `limits-and-compatibility.md` states it, and `idempotency.md` links it.
- A reader whose `baseUrl` redirects: a 3xx is never followed, and the call rejects with `INVALID_RESPONSE` while keeping `statusCode`. `errors.md` states it, because a silent redirect would send the token to another host.
- A reader who wants to retry a duplicate risk: ambiguous failures are not retried by default. `errors.md` states the default and that `retryAmbiguous: true` accepts the duplicate risk.

### Alternatives considered

| Alternative | Why it was rejected |
| --- | --- |
| Keep `clients/nodejs/README.md` as the full manual and link to it from `docs/guides/` | It mixes consumer and contributor content, its links into the monorepo are fragile on npmjs.com, and the npm copy only changes on publish, so it lags `main`. The consumer docs of the repo already live under `docs/guides/`. |
| One single-page `docs/guides/pidgey-nodejs/README.md` | Breaks the hub-and-parts shape the API guide set, and the same question would no longer be answered in the same-named page in both trees. |
| Generated API reference from the `.d.ts` declarations (TypeDoc or similar) | New tooling and a build step for a library with three exports and seven options; it documents signatures, not the retry, idempotency and cleartext behaviour that readers need. |

### Implementation notes

- Six new files, six rows in `docs/README.md`, one row in `AGENTS.md`, one generalized sentence in `AGENTS.md` rule 2, two touched rows in the area docs, one replaced sentence in the `pidgey-api` hub, and a demoted `clients/nodejs/README.md`. Nothing under `lib/`, `dist/` or `source/` moves.
- `AGENTS.md` rule 2 is the trap. It names `docs/guides/pidgey-api/` literally, so after this change a client-option edit has no stated obligation to update `docs/guides/pidgey-nodejs/`. Generalizing it is part of this issue, not a follow-up.
- The retry table is the single highest drift risk, and is resolved by not restating it (see Design decisions). `building-a-client.md` claims it is "the policy the official `pidgey-client` library ships", and `lib/retry.js` confirms it code by code: `NEVER_RETRIED`, `TRANSIENT`, `SMTP_TIMEOUT`, the unknown `SMTP_*` rule on `503`/`504`, and the 8000 ms cap. If `errors.md` restates that table, a change to `retry.js` now needs three documents updated. Prefer stating the library's codes and linking the policy.
- `clients/nodejs/README.md` sits inside the tarball and is asserted by `pack-files.txt`. Shortening it does not change the list, because the path is unchanged, but the pack smoke test still runs and installs the tarball, so a broken snippet in the shortened README is not caught by any check. The snippet has to be executed by hand before the change lands.
- No version bump: the release gate couples a `version` bump to a `CHANGELOG.md` heading. A documentation-only change leaves both alone, and the shortened README reaches npm with the next publish.
- The `pidgey-api` hub's sentence "The options of the packages are documented on their npm pages" becomes wrong the moment this tree exists, so it is replaced in this change set. The `Scenario | Option` table below it stays, because it answers a different question — which package to use — and that question is not the Node guide's subject.
- Placeholder discipline: every snippet uses `pdg_example…` and `example.com`, matching the rule in `docs/agents/clients.md`. No real host, token or address appears.
- The repo has no docs build and no link checker in CI, so nothing mechanical verifies this tree. Verification is manual and is listed below.

### Testing

Documentation has no automated suite in this repository. Verification is explicit and reproducible.

1. Link integrity: every relative link in the six files resolves on disk, and every anchor matches the heading it names as rendered (`./README.md` for the footer, `../pidgey-api/authentication.md` and siblings for the delegations).
2. Install and run: bring up the local stack (`docker compose`, with the dev Mailpit as the organization's SMTP connection), seed an organization, an active SMTP connection and a `send` token as `clients/scripts/integration_seed.mjs` does, and export the token as `PIDGEY_TOKEN`. In an empty project on Node.js 22.12, `npm install pidgey-client@0.1.0` (the `Unreleased` section of the changelog is empty, so npm `0.1.0` is what `main` documents), then run each JavaScript snippet with only `baseUrl` substituted by the local `http://localhost` address (loopback, so no `allowInsecureHttp` is needed), and paste the real output under the fence, restoring the placeholder host in it.
3. Retry cross-check: place the `errors.md` retry table beside `pidgey-api/building-a-client.md` and beside the code in `clients/nodejs/lib/retry.js`, and confirm all three agree on every code, on the `503`/`504` rule for unknown `SMTP_*` codes, on the backoff formula and on the 8000 ms cap.
4. Error surface: produce and paste at least `CLIENT_CONFIGURATION` (a bad option), a `400 VALIDATION_FAILED` with `details`, a `409 NO_SMTP_CONNECTION`, an `INVALID_RESPONSE` from a redirecting `baseUrl`, and an `ABORTED` from a fired signal. Each must appear with its real fields, and the non-enumerability of `body` must be shown once with `JSON.stringify(error)`.
5. `npm pack --dry-run --json` in `clients/nodejs/` after the README demotion: the file list must still match `pack-files.txt` line for line.
6. Fresh-reader test (recommended, not a merge gate): hand the tree and the install command to someone who has never used Pidgey and have them send one message and interpret one `409 NO_SMTP_CONNECTION`. Anything they had to ask about becomes a follow-up `Limitations` line or prerequisite.
7. Index check: `docs/README.md` lists all six files, `AGENTS.md` links the hub, and no file of the new tree names `pidgey-cli`.

## Benefits

- A Node.js consumer can go from `npm install` to interpreting a `PidgeyError` using one guide tree, without being sent to the npm page or to internal maintainer docs.
- One authoritative place per topic: the guide owns library behaviour, `pidgey-api/` owns wire-level rules, `docs/agents/` stays the internal as-built doc, and the npm README becomes a pointer.
- The npm tarball stops shipping contributor instructions.
- Generalizing `AGENTS.md` rule 2 makes keeping client guides in sync with client changes an explicit obligation.
