# Resolve through the selector and answer `422 UNKNOWN_INTEGRATION`

**Repository.** Add `ApiTokenRepository::hasLinkedIntegration(int $apiTokenId, int $organizationId, string $slug): bool`:

```sql
SELECT 1 FROM api_token_integrations l
JOIN integrations i ON i.id = l.integration_id
WHERE l.api_token_id = :api_token_id AND i.organization_id = :organization_id AND i.slug = :slug
LIMIT 1
```

It ignores `enabled` and active connections on purpose: it only answers "is this slug one of the token's links?".

**Exception.** Add `Pidgey\Http\UnknownIntegrationException extends HttpException`, with a constructor or a static factory giving `422`, `UNKNOWN_INTEGRATION` and `No integration with this slug is available to this API token`, following the style of `IdempotencyConflictException`. Expose the code and message as constants. `ErrorFormatter` already formats any `HttpException`.

**Handler.** Inject `ApiTokenRepository` into `SendMessageHandler` (`build()` uses `$container->apiTokenRepository()`). In `deliver()`:

1. call `findSendableForToken($token->id, $token->organizationId(), $message->integration)`;
2. if that returns `null` and `$message->integration !== null` and `!hasLinkedIntegration(...)`, throw `UnknownIntegrationException`;
3. otherwise, if it returns `null`, throw the existing `ConflictException` (`409 NO_SMTP_CONNECTION`).

The success path stays one query. The extra lookup runs only on failure and only when a selector was given. The three `422` causes (doesn't exist, not linked, other organization) all go through the same query and the same branch. `deliverReserved()` already formats the thrown error and calls `finish()`, which releases the key for a `4xx` that did not start SMTP. Check that `422` and `409` store nothing, as `409` does today.

Tests:

- `ApiTokenRepositoryTest`: `hasLinkedIntegration` is true for a linked slug, including a disabled integration and one without an active connection. It is false for an unlinked slug in the same organization, a slug from another organization, and a slug that doesn't exist.
- `SendMessageResolutionTest`:
  - with a token linked to two enabled integrations, each with an active connection, the selector picks the higher-id one over the lowest-id default;
  - the `422` body is byte-identical (timestamp aside) for a nonexistent slug, an unlinked same-organization slug and an other-organization slug, and never contains the slug;
  - `409 NO_SMTP_CONNECTION` for a linked integration that is disabled, and for one without an active connection;
  - without the field, the behaviour is unchanged (lowest-id candidate).
- `SendMessageIdempotencyTest`: with an `Idempotency-Key`, both `422 UNKNOWN_INTEGRATION` and the selector's `409` leave no stored row, and the same key can be reused afterwards.

## Files to Change

- `source/lib/Repository/ApiTokenRepository.php`: `hasLinkedIntegration()`.
- `source/lib/Http/UnknownIntegrationException.php` (new): the `422` error.
- `source/lib/Http/Handler/SendMessageHandler.php`: the new dependency, the selector passed to the query, and the `422`/`409` split.
- `source/tests/integration/Repository/ApiTokenRepositoryTest.php`: the lookup cases.
- `source/tests/integration/Http/Handler/SendMessageResolutionTest.php`: selector resolution, the identical `422`, and `409`.
- `source/tests/integration/Http/Handler/SendMessageIdempotencyTest.php`: the key is released on `422` and `409`.
- `source/tests/integration/Http/Handler/SendMessageHandlerTest.php`: adjust if it builds the handler by hand.
