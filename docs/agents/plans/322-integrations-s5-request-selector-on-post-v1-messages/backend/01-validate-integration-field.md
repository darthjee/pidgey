# Validate the `integration` field

Add an optional `?string $integration = null` to `Pidgey\Email\Message`, as its last constructor parameter so the existing callers (`TestEmail` and the tests) are unaffected.

In `MessageRules::forSend()`, add `public const INTEGRATION = 'integration'` and a rule set: `(new FieldRules(self::INTEGRATION))->optional()->notEmpty()->maxLength(64)->slug()`. Do **not** add `trim()`. Collect its errors **after** the body errors, so they come last in `details`, after `text or html is required`. Pass the value to `Message` (`null` when it is omitted).

Check that `FieldRules` produces exactly the messages in the shared contract. A non-string gives `integration must be a string`, `""` with `notEmpty()` gives `integration should not be empty`, and `slug()` anchors with `/D`, so `"billing\n"` fails.

Unit tests (`MessageRulesTest`, and `MessageTest` for the new property):

- absent and `null`: no error, and `integration` is `null`;
- `""`, `123`, `true`, `[]`: one error each, with the messages above;
- a 64-character value is accepted, and a 65-character one gets the length message;
- `Billing`, `bill ing`, `billing\n` and `bil_ling` get the format message;
- ` billing` is not trimmed, so it is rejected;
- order: with a missing body and an invalid `integration`, the `integration` error comes after `text or html is required`.

## Files to Change

- `source/lib/Email/Message.php`: the optional `integration` property.
- `source/lib/Http/MessageRules.php`: the `INTEGRATION` constant, the rule set and the error order.
- `source/tests/unit/Http/MessageRulesTest.php`: the edge-case table.
- `source/tests/unit/Email/MessageTest.php`: the default `null` and the value that was set.
