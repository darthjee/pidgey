# Issue: PidgeyError.message is documented as enumerable but is not

## Description

Found while resolving #295 (PR #297), which excluded changes to `clients/nodejs/lib/` and the area doc.

## Problem

The JSDoc of `clients/nodejs/lib/PidgeyError.js` and the fields table in `docs/agents/clients/nodejs.md` list `message` among the enumerable fields. It is passed to `super(message)`, so it is the standard non-enumerable `Error` property: `JSON.stringify(error)` and `{ ...error }` leave it out. A consumer who logs the enumerable fields loses the message.

`docs/guides/pidgey-nodejs/errors.md` describes the real behaviour, and tells consumers to add `error.message` by hand when they log the fields.

## Expected Behavior

Code, JSDoc, area doc and guide agree that `message` is enumerable: `JSON.stringify(error)` and `{ ...error }` include it, while `body` and `bodyTruncated` stay out.

## Solution

Make `message` an enumerable own property of `PidgeyError`, so the code matches the JSDoc and the area doc, and update the guide and the changelog.

In the constructor, after `super(message)`, redefine the property the `Error` constructor created:

```js
if (Object.hasOwn(this, 'message')) {
  Object.defineProperty(this, 'message', {
    value: this.message, enumerable: true, writable: true, configurable: true,
  });
}
```

`writable` and `configurable` stay `true`, as on a standard `Error`. The guard keeps the `Error` semantics when no message is given: `super(undefined)` creates no own `message`, and an enumerable `message: undefined` must not be added.

### Alternatives considered

- **Fix only the documentation** (JSDoc and area doc), keeping the behaviour. Rejected: the class already makes `name`, `code` and the other fields enumerable on purpose so that the error serializes into something useful in logs; `message` is the field a log needs most, and leaving it out makes every consumer add it by hand.
- **Add a `toJSON()` method.** Rejected: it fixes `JSON.stringify` only, not `{ ...error }` nor logger serializers that enumerate own properties, and it is a second place to keep in sync with the field list.

### Scope

In scope:

- `clients/nodejs/lib/PidgeyError.js`: the constructor change above. The JSDoc already lists `message` as enumerable; keep it.
- `clients/nodejs/specs/lib/PidgeyError_spec.js`: the specs below.
- `docs/agents/clients/nodejs.md`: the fields table already says `message` is enumerable; no change needed beyond checking it.
- `docs/guides/pidgey-nodejs/errors.md`: the Quick Start comment (`// no body, no bodyTruncated, no message`), its expected `JSON.stringify` output (which gains `"message"`), and the paragraph saying `message` is **not** enumerable and must be added by hand.
- `clients/nodejs/CHANGELOG.md`: an entry under `## Unreleased`, `### Changed`.

Out of scope:

- The CLI (`clients/cli/`): it reads `error.message` explicitly in `cli/Output.js`, so its output does not change.
- The planned Python client: Python exceptions have no enumerability; its own error spec decides how its fields serialize.
- A version bump: the change waits in `Unreleased` for the next release.

### Backward compatibility

Not breaking under [the versioning rules](../clients.md#what-is-breaking): no field is removed, renamed or retyped, and the change only adds `message` to what `JSON.stringify(error)`, `{ ...error }` and enumerating loggers produce. It is a patch-level change on `0.x`. A consumer who already adds `error.message` by hand keeps working (the key is just set twice to the same value).

### Edge cases

- **`util.inspect` / `console.log(error)`**: Node does not repeat `message` in the property list when it already shows in the stack header, so the output does not get a duplicate line (checked on Node 22).
- **Key order**: redefining an existing own property keeps its position, so `JSON.stringify` gives `message` first, then `name`, `code`, `possiblySent`, the optional fields.
- **`body` and `bodyTruncated`** stay non-enumerable; nothing changes for them.
- **No message given**: see the guard above; `message` stays inherited and absent from serializations.

### Testing strategy

In `specs/lib/PidgeyError_spec.js`:

- the own property descriptor of `message` is enumerable (and writable);
- `JSON.stringify(error)` includes `message`, and `Object.keys({ ...error })` contains `message`;
- with no message given, `Object.hasOwn(error, 'message')` is `false`;
- the existing specs (`body`/`bodyTruncated` not enumerable) keep passing.

The Quick Start of the guide is checked by its expected output, updated to include `"message"`.

### Performance & security

No performance impact. Security: the message never contains the token (`errors.md` already promises it), and it is already printed in logs through the stack trace, so making it enumerable does not widen what reaches a log.

## Benefits

- A logged or serialized `PidgeyError` keeps its message without consumers adding it by hand.
- The JSDoc, the area doc and the usage guide describe the same behaviour, and a spec pins it.
