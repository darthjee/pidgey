# Nodejs Plan: PidgeyError.message is documented as enumerable but is not

Main plan: [plan.md](plan.md)

## Overview

`PidgeyError` passes its message to `super(message)`, so `message` is the standard non-enumerable `Error` property, while the JSDoc of `lib/PidgeyError.js` and the fields table of `docs/agents/clients/nodejs.md` say it is enumerable. Make it enumerable in the constructor, pin it with specs, and update the guide `docs/guides/pidgey-nodejs/errors.md` (which documents today's behaviour) and the changelog.

## Context

- Decided in the issue: make `message` enumerable (not a docs-only fix, not a `toJSON()`), only when a message was given, with `writable` and `configurable` kept `true`.
- Not breaking per `docs/agents/clients.md#what-is-breaking`: no field removed or renamed; it is a patch-level change and waits under `## Unreleased`.
- `util.inspect` does not repeat `message` in the property list (checked on Node 22), and redefining the existing own property keeps its position, so `Object.keys(error)` starts with `message`.
- AGENTS.md rule 2: a change of client behaviour updates its client guide in the same change set.

## Implementation Steps

### Step 1 — Make `message` enumerable and pin it in specs

In the `PidgeyError` constructor, right after `super(message)` (before `this.name = ...`, so the key order stays `message`, `name`, `code`, ...), add:

```js
if (Object.hasOwn(this, 'message')) {
  Object.defineProperty(this, 'message', {
    value: this.message, enumerable: true, writable: true, configurable: true,
  });
}
```

The class JSDoc already lists `message` among the enumerable fields; keep it, and add one sentence saying `message` is made enumerable on purpose (unlike a plain `Error`) so serializers keep it.

In `specs/lib/PidgeyError_spec.js`:

- update the `are set and enumerable when given` expectation to `['message', 'name', 'code', 'possiblySent', 'statusCode', 'details', 'smtp']`;
- add a `describe('message')` with: its own descriptor is enumerable and writable; `JSON.stringify(error)` contains `"message":"boom"`; `Object.keys({ ...error })` contains `message`; with `new PidgeyError()` (no message), `Object.hasOwn(error, 'message')` is `false` and `JSON.stringify` has no `message` key; `inspect(error)` contains `boom` only once (no duplicated `message:` line).

Run the whole suite: other specs (`response_map_spec.js`, contract specs) that compare `Object.keys` or serialized errors must still pass; fix any expectation that listed the old key set.

### Step 2 — Update the guide and the changelog

- `docs/guides/pidgey-nodejs/errors.md`:
  - Quick Start: the comment becomes `// no body, no bodyTruncated`; the expected output line becomes `{"message":"The organization has no active SMTP connection","name":"PidgeyError","code":"NO_SMTP_CONNECTION","possiblySent":false,"statusCode":409}` (run the snippet logic, or a local `PidgeyError` with those fields, to confirm the exact string).
  - "The PidgeyError fields": replace the paragraph saying `message` is **not** enumerable with one saying `message`, `code`, `statusCode`, `details`, `smtp`, `possiblySent` and `name` are enumerable, so `JSON.stringify(error)` and `{ ...error }` keep the message, while `body` and `bodyTruncated` are not.
  - Search the rest of `docs/guides/pidgey-nodejs/` for other mentions of a non-enumerable `message` and align them.
- `docs/agents/clients/nodejs.md`: the fields table already lists `message` as enumerable; leave it, only check nothing else in the file contradicts it.
- `clients/nodejs/CHANGELOG.md`: under `## Unreleased`, add `### Changed` with an entry: `PidgeyError.message` is now enumerable, so `JSON.stringify(error)`, `{ ...error }` and enumerating loggers include it (as documented).

## Files to Change

- `clients/nodejs/lib/PidgeyError.js` — redefine `message` as enumerable after `super(message)`; JSDoc sentence.
- `clients/nodejs/specs/lib/PidgeyError_spec.js` — updated key list; new `message` specs.
- `docs/guides/pidgey-nodejs/errors.md` — Quick Start comment and output; fields paragraph.
- `clients/nodejs/CHANGELOG.md` — `Unreleased` / `Changed` entry.

## CI Checks

- `clients/nodejs`: `yarn lint`, `yarn typecheck`, `yarn test` (and `yarn coverage`), the CircleCI jobs flattening `clients/nodejs` to the root.

## Notes

- Out of scope: `clients/cli/` (it prints `error.message` explicitly in `cli/Output.js`, so its output is unchanged), the planned Python client, and a version bump.
- No change to the generated types or `dist/` is expected: `message` stays a `string` on an `Error` subclass.
