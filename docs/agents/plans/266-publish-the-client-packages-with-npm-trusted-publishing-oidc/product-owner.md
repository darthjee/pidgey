# Product-Owner Plan: Publish the client packages with npm trusted publishing (OIDC)

Main plan: [plan.md](plan.md)

## Shared contracts

Document, without changing, everything in [plan.md § Shared contracts](plan.md#shared-contracts): the executor image and why, the `release_publish.sh` OIDC behaviour and messages, `trust_setup.sh`, the tests, and the `pidgey-npm` context holding no variable. Dates of reads: npm `lib/utils/oidc.js` and `npm help trust` / `npm help stage` (npm 11.17, 2026-11-30); nodejs.org `index.json` (2026-11-30).

## Steps

- [01 — Rewrite the npm parts of the deployment docs](product-owner/01-deployment-docs.md)
- [02 — Update the known gaps](product-owner/02-known-gaps.md)
- [03 — Update the client and packaging docs](product-owner/03-client-and-packaging-docs.md)

## Notes

- Facts that changed since #254: `pidgey-client@0.1.0` is on npm (published 2026-11-30, with a `0.0.0-stage` stub npm created for the new name); check `npm view pidgey-cli` when implementing and describe the real state, not an assumed one.
- Keep links between the docs valid (anchors change when headings change).
