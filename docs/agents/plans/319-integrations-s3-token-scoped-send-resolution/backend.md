# Backend Plan: Integrations S3: token-scoped send resolution

Main plan: [plan.md](plan.md)

## Shared contracts

- Produce the new message `No SMTP connection is available for this API token` for `409 NO_SMTP_CONNECTION` (code and status unchanged).
- Produce the OpenAPI text change in `source/openapi/v1.json`: the `409` description parenthetical becomes `(no SMTP connection is available for this API token)` and the example `message` becomes the new text. No schema change. `nodejs` regenerates its types from this file.
- Resolution rule: linked to the token, same organization (from the token row), enabled, active connection, lowest `integrations.id`; one query.

## Steps

- [01 — Add token-scoped resolution to the SMTP connection repository](backend/01-repository-resolution.md)
- [02 — Resolve per token in the send handler, with new message and fixtures](backend/02-send-handler.md)
- [03 — Update the OpenAPI document's 409 wording](backend/03-openapi-wording.md)

## CI Checks

- `source/`: `make` backend lint and tests in Docker. The CI jobs are `backend_checks` (lint and the OpenAPI breaking-change check) and `backend_tests` (PHPUnit with MySQL and Mailpit). Run them the way `docs/agents/contributing.md` documents.

## Notes

- Do not touch `activate`/`deactivate`: they stay per organization until S4, which keeps at most one active connection per organization (the rollout spec relies on that).
- Nothing about the request selector beyond the nullable repository parameter: no payload field, no validation, no fingerprint change, no `UNKNOWN_INTEGRATION`. All of that is S5.
- `docs/agents/` is owned by `product-owner`/`architect`; do not edit it here.
