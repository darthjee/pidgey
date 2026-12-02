# Product Owner Plan: Add API usage guides for third-party clients

Main plan: [plan.md](plan.md)

## Shared contracts

Consumes the capture directory `.claude/state/issue-290/captures/` produced by `infra` ([plan.md](plan.md#shared-contracts)). Every `curl` example and expected output in the guides is taken from a transcript there, with real tokens shown as `pdg_example…` placeholders and the host shown as `https://pidgey.example.com` (the transcripts' `http://localhost:8080` is only used in the "local development" note). A scenario with no transcript (`403` missing scope, `504`, `502 SMTP_PROTOCOL_ERROR`, `409 IDEMPOTENCY_KEY_IN_USE`, and `502 SMTP_REJECTED` when `env.txt` says `not-produced`) is documented from `docs/agents/` with its body built from the fixed message in `docs/agents/email/failures.md`, and the guide marks that example "shape from the contract, not a captured run".

## Steps

- [01 — Hub and docs index](product-owner/01-hub-and-index.md)
- [02 — Authentication and sending](product-owner/02-authentication-and-sending.md)
- [03 — Idempotency and errors](product-owner/03-idempotency-and-errors.md)
- [04 — Building a client and limits](product-owner/04-building-a-client-and-limits.md)
- [05 — AGENTS.md and verification](product-owner/05-agents-md-and-verification.md)

## Notes

- Follow the issue's "Writing rules for every file in the tree" literally for every file: fixed anatomy, real fence languages, expected output under every example, tables for every field/header/status, `| Scenario | Option |` tables, one `**Do not:**` line per critical section, relative links with anchors, no link into `docs/agents/`, no `github.com/.../blob/...` link, `pdg_example…` tokens and `example.com` hosts only, HTTPS except `localhost`/`127.0.0.1`.
- **Correction to the issue text.** The issue's edge-case list says `error.smtp` is "present for a protocol error". `docs/agents/email/failures.md` (code table) says `SMTP_PROTOCOL_ERROR` never carries `error.smtp`. The guides follow `failures.md`: `error.smtp` is absent for both `SMTP_TIMEOUT` and `SMTP_PROTOCOL_ERROR`.
- **403 missing scope.** v1 has only the `send` scope and token creation rejects unknown scopes, so a token without `send` cannot be created through the API. `errors.md` keeps the `403 FORBIDDEN` row (it is part of the contract) and says it cannot happen with a token created through Pidgey today; the cross-site `403` stays as is.
- `building-a-client.md` must match `docs/agents/clients/nodejs.md` "Retry policy"; where the issue text and the shipped client disagree, the client wins.
- `AGENTS.md` and `docs/README.md` are root/cross-cutting files normally owned by the architect; they are in this plan because the change is documentation-only and must land in one change set. The architect reviews them.
- Ownership of `docs/guides/` in `.claude/agents/*.md` is not changed by this issue ("Nothing else moves"); if needed it is a follow-up.
