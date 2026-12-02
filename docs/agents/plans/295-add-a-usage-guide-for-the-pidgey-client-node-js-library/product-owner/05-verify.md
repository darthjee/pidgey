# Verify the snippets and the cross-checks

Run the manual checks from the issue's Testing section. Never run `npm`/`yarn` on the host; use the compose services.

1. Bring up the local stack the way `make clients-integration` does:
   - `docker compose up -d mysql mailpit-plain`;
   - prepare and start `integration_app`;
   - seed a `send` token with `clients/scripts/integration_seed.mjs`, run inside `docker compose run --rm clients`.
   - Keep the token out of logs and redirect it to a private file, as `integration.sh` does.
2. In an empty directory inside the `clients` container (Node.js 22.12+):
   - `npm install pidgey-client@0.1.0`;
   - run each snippet of the tree with `PIDGEY_TOKEN` exported and `baseUrl` substituted by the stack's address.
   - The compose host `http://integration_app` is not loopback, so add `allowInsecureHttp: true` **for the verification run only**. The published snippet stays unchanged.
   - Paste the real output under each fence, with the placeholder host restored.
3. Produce and paste real errors:
   - `CLIENT_CONFIGURATION` (bad option);
   - `400 VALIDATION_FAILED` with `details`;
   - `409 NO_SMTP_CONNECTION` (the seed's no-connection token);
   - `INVALID_RESPONSE` from a redirecting `baseUrl`;
   - `ABORTED` from a fired signal;
   - `JSON.stringify(error)` showing that `body` is absent.
4. Retry cross-check: compare `errors.md` against `../pidgey-api/building-a-client.md` and `clients/nodejs/lib/retry.js` (`NEVER_RETRIED`, `TRANSIENT`, `SMTP_TIMEOUT`, unknown `SMTP_*` on `503`/`504`, `MAX_BACKOFF_MS = 8000`).
5. Link integrity: every relative link and anchor in the six files resolves.
6. `grep -rn pidgey-cli docs/guides/pidgey-nodejs` is empty.
7. Every option's default and rule appears in exactly one owning page.

## Files to Change
- `docs/guides/pidgey-nodejs/*.md` — paste the real outputs and fix anything the checks find.
