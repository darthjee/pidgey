# Plan: Add API usage guides for third-party clients

Issue: [290-add-api-usage-guides-for-third-party-clients.md](../../issues/290-add-api-usage-guides-for-third-party-clients.md)

## Overview

Documentation-only change: a consumer-facing guide tree under `docs/guides/pidgey-api/` (hub plus six parts), a new `docs/README.md`, and three edits to `AGENTS.md`. The issue requires every `curl` example to be executed against a live local stack, so the work is split: `infra` brings up and seeds the compose stack and captures real request/response transcripts; `product-owner` writes the guides from those transcripts and the `docs/agents/` contracts. No code, OpenAPI document or client package changes.

## Agents involved

- [infra](infra.md) — runs first: stack, seed data, captured transcripts.
- [product-owner](product-owner.md) — runs second: the seven guide files, `docs/README.md`, `AGENTS.md`, verification.

## Shared contracts

**Capture directory.** `infra` writes every transcript under `.claude/state/issue-290/captures/` (gitignored via `.claude/state/`; never committed). `product-owner` reads them from there.

**`env.txt`** in that directory, `key=value` lines:

- `BASE_URL=http://localhost:8080`
- `ORG_SEND_TOKEN=<real token of the approved org with an active Mailpit connection>`
- `ORG_NOCONN_TOKEN=<real token of an org with no active SMTP connection>`
- `REVOKED_TOKEN=<real revoked token>`
- `USERNAME=` / `PASSWORD=` used for the login example
- `SMTP_REJECTED=produced|not-produced` plus one line of reason when not produced

**One file per scenario**, named `NN-<slug>.txt`, each containing, in this order:

1. The exact command run (a single `curl -sS -i ...` invocation, copyable).
2. A `---` line.
3. The raw response: status line, the relevant headers (`Content-Type`, `Set-Cookie` with its value redacted to `access_token=<redacted>`, `Idempotent-Replayed`), a blank line, then the body exactly as returned.

Required scenarios (slugs are fixed so `product-owner` can find them):

| NN-slug | Request | Expected |
| --- | --- | --- |
| `01-login` | `POST /auth/login.json` `{username,password}` | `201`, `Set-Cookie: access_token=...`, `user` payload |
| `02-create-token` | `POST /api-tokens.json` `{"name":"Shop backend","scopes":["send"]}` with the cookie | `201`, `apiToken.token` |
| `03-list-tokens` | `GET /api-tokens.json` | `200`, a revoked row with `revokedAt` |
| `04-revoke-token` | `DELETE /api-tokens/:id.json` | `204` |
| `05-revoke-again` | same `DELETE` again | `204` |
| `06-send-text` | `POST /v1/messages` text only | `200` `{status:"sent",smtp:{code,message}}` |
| `07-send-both` | `text` + `html` | `200` |
| `08-send-with-key` | with `Idempotency-Key: order-1042-confirmation` | `200` |
| `09-replay` | same key, same body | `200`, `Idempotent-Replayed: true` |
| `10-key-reused` | same key, different body | `422 IDEMPOTENCY_KEY_REUSED` |
| `11-no-connection` | `ORG_NOCONN_TOKEN` | `409 NO_SMTP_CONNECTION` |
| `12-revoked-token` | `REVOKED_TOKEN` | `401 UNAUTHORIZED` |
| `13-no-token` | no `Authorization` | `401 UNAUTHORIZED` |
| `14-cookie-on-v1` | `access_token` cookie, no Bearer | `401 UNAUTHORIZED` |
| `15-missing-body` | neither `text` nor `html` (and an empty-string variant) | `400 VALIDATION_FAILED` |
| `16-subject-255` / `17-subject-256` | 255 vs 256 character `subject` | `200` / `400` |
| `18-bad-json` | malformed JSON | `400 BAD_REQUEST` |
| `19-wrong-content-type` | `Content-Type: text/plain` | `415 HTTP_415` |
| `20-too-large` | body over 1 MiB | `413 HTTP_413` |
| `21-openapi` | `GET /v1/openapi.json` with an invalid Bearer header (`-o /dev/null -w '%{http_code}'` plus the first lines of the body) | `200` |
| `22-smtp-rejected` | only if producible (see infra step 03) | `502 SMTP_REJECTED` |

Scenarios not producible locally (`403` missing scope, `504 SMTP_TIMEOUT`, `502 SMTP_PROTOCOL_ERROR`, `409 IDEMPOTENCY_KEY_IN_USE`, lease expiry) are not captured; `product-owner` documents them from `docs/agents/` and marks their bodies as taken from the contract, not from a run.
