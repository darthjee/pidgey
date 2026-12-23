# Add validation rules and the response payload

Add the request body's field rules and the response item's JSON shape, both specified in the
issue's "API contract" (`## Expected Behavior`).

**Validation** (`integrationId`, `page`, `perPage` — see the issue for exact bounds and
defaults): follow the `Validator`/`IntegerRules` pattern already used by
`SmtpConnectionRules::validate()` (`$validator->integer(...)->range(min, max)`), not a
hand-rolled check. `page` and `perPage` are optional with defaults (`1` and `20`): since
`IntegerRules::value()`/`isOmitted()` only resolve "not given" vs. "given", the defaults are
applied by the caller (the new rules class) after `Validator::validated()` returns, not
inside `IntegerRules` itself. `integrationId` stays nullable with no default — it is a
filter, and "not given" means "no filter".

**Response payload**: `IntegrationRequestLogPayload implements JsonSerializable`, wrapping an
`IntegrationRequestLogOverview`, mirroring `IntegrationPayload`'s shape — `id`,
`integrationId`, `integrationSlug`, `to` (from `IntegrationRequestLog::$recipient`, renamed —
see the issue for why), `status` (the enum's `->value`), `createdAt` (via
`Timestamp::format()`, same as every other payload).

## Files to Change

- `source/lib/Http/IntegrationRequestLogSearchRules.php` (new) — validates the search body
  and returns the three resolved values (with `page`/`perPage` defaults applied), following
  `IntegrationRules`' `final class` + static method shape.
- `source/lib/Http/IntegrationRequestLogPayload.php` (new) — `JsonSerializable` item,
  following `IntegrationPayload`.
