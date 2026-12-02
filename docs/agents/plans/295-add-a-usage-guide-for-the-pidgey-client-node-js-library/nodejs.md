# Nodejs Plan: Add a usage guide for the pidgey-client Node.js library

Main plan: [plan.md](plan.md)

## Shared contracts

- Link to the guide with the absolute URL `https://github.com/darthjee/pidgey/blob/main/docs/guides/pidgey-nodejs/README.md`, never a relative path: the README renders on npmjs.com.
- Every section removed from the README is owned by a page of that guide, written by product-owner. Do not copy its content.
- Snippet conventions:
  - ESM;
  - token from `process.env.PIDGEY_TOKEN`;
  - `baseUrl: 'https://pidgey.example.com'`;
  - addresses at `example.com`.

## Implementation Steps

### Step 1 — Shorten the README to a pointer

Rewrite `clients/nodejs/README.md` to at most about 40 lines.

Keep:
- `# pidgey-client`;
- one sentence on what it does;
- the Node.js `>=22.12.0` requirement;
- `npm install pidgey-client`;
- a minimal ESM usage snippet with its expected result;
- the link to the guide (absolute URL);
- the repository link;
- the license.

Remove:
- the `Options` table and `Cleartext transport`;
- `Errors`, the client-local codes and `possiblySent`;
- `Retries`;
- `Abort and timeout`;
- `Connections`;
- `TypeScript`;
- the "For contributors" paragraph (already in `docs/agents/clients/nodejs.md`).

Run the kept snippet by hand before landing. The pack smoke test installs the tarball but does not execute README code.

### Step 2 — Confirm the tarball is unchanged

Run the package checks in the compose service (`make clients-checks`, or `docker compose run --rm clients clients/scripts/checks.sh`), which includes the pack check. `npm pack --dry-run --json` must still match `clients/nodejs/pack-files.txt` line for line. The README path is unchanged, so `pack-files.txt` must not be edited.

## Files to Change
- `clients/nodejs/README.md` — shortened to a pointer.

## CI Checks
- `clients/`: `make clients-checks` (CI job: `clients_checks`)

## Notes
- No change to `lib/`, `types/`, `dist/`, `package.json`, `CHANGELOG.md` or `pack-files.txt`, and no version bump. The shortened README ships with the next publish.
