# Backend Plan: Integrations S5: request selector on POST /v1/messages

Main plan: [plan.md](plan.md)

## Shared contracts

The backend produces everything in [plan.md › Shared contracts](plan.md#shared-contracts): the `integration` request field and its validation messages, `422 UNKNOWN_INTEGRATION`, the unchanged `409 NO_SMTP_CONNECTION`, the fingerprint rule, and the OpenAPI document that the nodejs agent regenerates its types from.

## Steps

- [01 — Validate the `integration` field](backend/01-validate-integration-field.md)
- [02 — Add the selector to the idempotency fingerprint](backend/02-fingerprint.md)
- [03 — Resolve through the selector and answer `422 UNKNOWN_INTEGRATION`](backend/03-resolution-and-422.md)
- [04 — OpenAPI document](backend/04-openapi.md)

## CI Checks

- `source/`: `make tests` (or `docker compose run --rm tests sh -c "composer lint && composer tests"`). CI jobs: `backend_checks`, `backend_tests`.
- OpenAPI additive-only: `make openapi-diff` (`scripts/check_openapi_breaking.sh` against `origin/main`).

## Notes

- `findSendableForToken()` already takes `?string $integrationSlug` (S3). Do not change its query, so a successful send stays at one query.
- Never log or echo the submitted slug in error messages.
- Every value that reaches the slug filter has passed format validation, and PDO binds it.
