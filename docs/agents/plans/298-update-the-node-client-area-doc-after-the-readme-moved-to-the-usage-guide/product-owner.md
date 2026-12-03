# Plan: Update the Node client area doc after the README moved to the usage guide

Issue: [298-update-the-node-client-area-doc-after-the-readme-moved-to-the-usage-guide.md](../../issues/298-update-the-node-client-area-doc-after-the-readme-moved-to-the-usage-guide.md)

## Overview
Move two attributions in `docs/agents/clients/nodejs.md` from the README to the usage guide's `sending.md`, and reword the "Node.js version" sentence in `docs/agents/clients.md` so it no longer quotes a phrase both READMEs share.

## Context
#295 (PR #297) shortened `clients/nodejs/README.md` to a quick start plus a link to `docs/guides/pidgey-nodejs/README.md`. The `AbortSignal.timeout(ms)` example now lives in `docs/guides/pidgey-nodejs/sending.md` under `## Timeouts` (and its `## Quick reference`); connection reuse and undici's `setGlobalDispatcher` now live under `## Connections` of the same file. The Node README says "Requires Node.js `>=22.12.0`", while the CLI README still says "Requires Node.js 22.12 or later".

## Implementation Steps

### Step 1 — Re-attribute the two paragraphs in the Node area doc
In `docs/agents/clients/nodejs.md`:

- **Worst-case duration** (around line 160): replace "the README shows `send(msg, { signal: AbortSignal.timeout(ms) })` to bound the whole call" with wording that credits the guide, linking `[sending.md](../../guides/pidgey-nodejs/sending.md#timeouts)`.
- **Connections** (around line 165): replace "the README says so, and that undici's `setGlobalDispatcher` tunes this process-wide" with wording that credits `[sending.md](../../guides/pidgey-nodejs/sending.md#connections)`.

Keep the rationale and the **Rejected** notes of both paragraphs unchanged, and keep the doc's line wrapping (about 100 columns). Leave the "Published files" row (npm adds `README.md`) as is: it is still true. Re-grep the file for `README` afterwards to confirm no other stale claim remains.

### Step 2 — Reword the Node.js version sentence in the clients overview
In `docs/agents/clients.md`, `### Node.js version` (around line 80): replace `their READMEs say "Node.js 22.12 or later"` with a non-quoting phrasing, e.g. "their READMEs state the Node.js 22.12 minimum". Do not change either README.

## Files to Change
- `docs/agents/clients/nodejs.md` — "Worst-case duration" and "Connections" paragraphs credit the usage guide instead of the README.
- `docs/agents/clients.md` — "Node.js version" sentence no longer quotes a shared README phrase.

## Notes
- Relative links from `docs/agents/clients/nodejs.md` to the guide go up two levels: `../../guides/pidgey-nodejs/sending.md`. Verify the anchors `#timeouts` and `#connections` match the headings `## Timeouts` and `## Connections`.
- No CI job lints `docs/`; no code, spec or package change, so no client checks need to run.
- `docs/agents/clients/cli.md` is out of scope: the CLI README was not shortened.
