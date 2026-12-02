# Write the hub

Create `docs/guides/pidgey-nodejs/README.md`, shaped like `docs/guides/pidgey-api/README.md`:

- `# Using The Pidgey Node.js Client` (or a similar Title Case title).
- `**Minimum version:** pidgey-client 0.1.0 on Node.js 22.12 or later.`
- A 2–4 line intro: what the library is (the official Node.js client for sending through Pidgey), who the guide is for, and what it covers.
- `## Table of Contents`: one linked entry with one phrase for each of the five parts.
- `## Prerequisites`: a table listing a reachable Pidgey over HTTPS, a `send`-scoped token, an active SMTP connection, and Node.js 22.12+. The token row links to `../pidgey-api/authentication.md` for obtaining one.
- `## Quick Start`:
  - `npm install pidgey-client`;
  - a seven-line ESM snippet that builds the client with `process.env.PIDGEY_TOKEN` and calls `send`;
  - the real resolved result under the fence;
  - one line linking `../pidgey-api/authentication.md` for getting a token.
- `## Quick reference`: one row per option (`token`, `baseUrl`, `allowInsecureHttp`, `timeoutMs`, `maxRetries`, `retryAmbiguous`, `retryDelayMs`) and per export (`PidgeyClient`, `PidgeyError`, `VERSION`). Columns are name, one-phrase purpose, and `Described in` link. No defaults and no rules.
- `## TypeScript`: the text and snippet moved from the npm README:
  - declarations ship in the package and are generated from the `/v1` OpenAPI document;
  - they type `send` and `PidgeyError.details`/`smtp`;
  - no `@types` package is needed.
- `## Limitations`:
  - Node.js 22.12+, because `require(esm)` is unflagged only from 22.12; a CommonJS consumer uses `require(esm)`;
  - ESM-only examples;
  - a link to `./limits-and-compatibility.md`.
- A `Scenario | Option` table, e.g.:
  - first send → Quick Start;
  - a `CLIENT_CONFIGURATION` on `http://` → authentication;
  - deciding whether to retry → errors;
  - bounding the total time → sending;
  - upgrading → limits-and-compatibility.

## Files to Change
- `docs/guides/pidgey-nodejs/README.md` — new hub.
