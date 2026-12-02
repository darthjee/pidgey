# Hub and docs index

Write the hub and the repository-level docs index.

- `docs/guides/pidgey-api/README.md` per the issue's Semantics item 1: Title Case title, `**Minimum version:**` line naming the capability floor (a Pidgey that serves `POST /v1/messages`; `Idempotency-Key` and `/v1/openapi.json` named as capabilities, no release number), 2–4 line intro, `## Table of Contents` with one link + one phrase per part (all seven files), `## Prerequisites` (a reachable Pidgey over HTTPS, an account in an organization with an approved user, an active SMTP connection configured by an admin), `## Before you build your own client` (npm links for `pidgey-client` and `pidgey-cli`, one line each), `## Quick Start` (the shortest path: log in → create token → send, linking to the parts; any example shown here is also in a part), a pointer to `GET /v1/openapi.json` for generated types, `## Limitations`.
- `docs/README.md`: one `| File | Contents |` table, one row for the hub and one per part, structured so a second product guide needs only new rows.

## Files to Change
- `docs/guides/pidgey-api/README.md` — new.
- `docs/README.md` — new.
