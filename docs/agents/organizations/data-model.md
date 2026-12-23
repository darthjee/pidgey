# Data Model

```text
organizations 1──N integrations 1──N smtp_connections
organizations 1──N api_tokens   N──N integrations      (through api_token_integrations)
```

An SMTP connection reaches its organization through its integration.

| File | Content |
| --- | --- |
| [conventions.md](data-model/conventions.md) | Keys, foreign keys, timestamps, token hashes, charset. |
| [organizations-and-users.md](data-model/organizations-and-users.md) | `organizations`, `users`. |
| [refresh-tokens.md](data-model/refresh-tokens.md) | `refresh_tokens` (admin UI sessions). |
| [password-reset-tokens.md](data-model/password-reset-tokens.md) | `password_reset_tokens` (account recovery). |
| [authorization-requests.md](data-model/authorization-requests.md) | `authorization_requests` (device authorization). |
| [account-edit-lockouts.md](data-model/account-edit-lockouts.md) | `account_edit_lockouts` (account-edit attempt lockout). |
| [api-tokens.md](data-model/api-tokens.md) | `api_tokens`. |
| [integrations.md](data-model/integrations.md) | `integrations` (named senders; the `default` one; deletion). |
| [api-token-integrations.md](data-model/api-token-integrations.md) | `api_token_integrations` (links between API tokens and integrations). |
| [smtp-connections.md](data-model/smtp-connections.md) | `smtp_connections`. |
| [smtp-test-limits.md](data-model/smtp-test-limits.md) | `smtp_test_limits` (per-organization test-email window and lease). |
| [idempotency-keys.md](data-model/idempotency-keys.md) | `idempotency_keys` (per-organization `Idempotency-Key` answers of `POST /v1/messages`). |
| [integration-request-logs.md](data-model/integration-request-logs.md) | `integration_request_logs` (per-organization record of every send attempted through `POST /v1/messages`). |

`schema_migrations` is owned by the migrations runner and specified in
[architecture/database.md](../architecture/database.md).
