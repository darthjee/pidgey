# Issue: Update the Node client area doc after the README moved to the usage guide

## Description
Found while resolving #295 (PR #297), which left `docs/agents/clients/nodejs.md` out of scope. #295 shortened `clients/nodejs/README.md` to a quick start plus a pointer to the usage guide under `docs/guides/pidgey-nodejs/`.

## Problem
Two paragraphs of `docs/agents/clients/nodejs.md` (section on timeouts and connections) still credit the README with content it no longer has:

- **Worst-case duration** says "the README shows `send(msg, { signal: AbortSignal.timeout(ms) })` to bound the whole call". That example now lives in the guide's [Timeouts](../../guides/pidgey-nodejs/sending.md#timeouts) section (and the quick reference of `sending.md`).
- **Connections** says connection reuse and undici's `setGlobalDispatcher` are described in the README. That text now lives in the guide's [Connections](../../guides/pidgey-nodejs/sending.md#connections) section.

Also, `docs/agents/clients.md` ("Node.js version") says both packages' READMEs say "Node.js 22.12 or later". The CLI README still does, but the Node README now says "Requires Node.js `>=22.12.0`": same requirement, no longer a literal quote.

## Expected Behavior
- Both paragraphs credit `docs/guides/pidgey-nodejs/sending.md` instead of the README, linking to the `#timeouts` and `#connections` sections.
- Every other mention of the README in `docs/agents/clients/nodejs.md` is checked. Today the only other one is the "Published files" row (npm adds `README.md` to the package), which stays true and is left unchanged.
- The rationale and **Rejected** notes in both paragraphs are unchanged; only the attribution moves.
- The "Node.js version" sentence in `docs/agents/clients.md` is reworded so it no longer quotes a shared literal phrase, e.g. "their READMEs state the Node.js 22.12 minimum".

## Solution
Documentation-only change to `docs/agents/clients/nodejs.md` and `docs/agents/clients.md`; no code, tests, READMEs or package files change.

Out of scope: `docs/agents/clients/cli.md`, whose README was not shortened.
