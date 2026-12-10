# `integrationIds` validation

Extend `ApiTokenRules::forCreate` to validate the shape of `integrationIds`, alongside `name` and `scopes`, reporting every error at once. Errors are ordered name, then scopes, then integrationIds.

- New constants:
  - `INTEGRATION_IDS = 'integrationIds'`
  - `INTEGRATION_IDS_NOT_ARRAY = 'integrationIds must be an array'`
  - `INTEGRATION_IDS_NOT_INTEGER = 'each value in integrationIds must be an integer'`
  - `INTEGRATION_IDS_INVALID = "integrationIds must be a non-empty list of the organization's integrations"`
- Validation rules:
  - Missing, `null`, a non-list array or a scalar → `NOT_ARRAY`.
  - Any element that is not `is_int` → `NOT_INTEGER`. Strings, floats (`3.0` included) and booleans fail.
  - An empty list → `INVALID`, the shared message.
- Return shape: `{name, scopes, integrationIds: list<int>}`, with `integrationIds` de-duplicated (`array_values(array_unique(...))`).
- Ids `<= 0` pass the shape check. They are rejected by the existence check (step 03) with the shared message, so the shape stage never reveals anything about ids.

Unit tests (`tests/unit/Http/ApiTokenRulesTest.php` or the existing equivalent):
- each message;
- de-duplication;
- errors combined with name and scopes errors;
- a float with no fraction and a numeric string are rejected.

## Files to Change
- `source/lib/Http/ApiTokenRules.php` — the new field and messages
- `source/tests/unit/Http/ApiTokenRulesTest.php` (or the existing test of the rules) — new cases
