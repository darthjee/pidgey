# Issue: Send the Node.js library version in User-Agent and release it

**Spec hub:** [docs/agents/specs/client-version-logging.md](docs/agents/specs/client-version-logging.md)

## Description

This issue implements part of the spec for #403. The spec hub is the path in this issue's `**Spec hub:**` pointer. The hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [Node.js library](docs/agents/specs/client-version-logging.md#nodejs-library)

### Scope

In scope: the `User-Agent` header and the `application` option in `clients/nodejs/`, their specs, the library docs, and the `0.3.0` release of `pidgey-client`.

Out of scope: the CLI passing `application` and its release (#409), and the server log line (#407, done).

### Dependencies

None.

## Problem

The server logs the client type and version of each send request from `User-Agent`. The Node.js library does not send its version, so it shows only as `node`.

## Expected Behavior

- Every request carries the library's product in `User-Agent`.
- A valid `application` value precedes it; an invalid one throws `CLIENT_CONFIGURATION`.
- Jasmine covers the header and the option, valid and invalid.
- The changelog, client docs and guide describe the change, and the package version is `0.3.0`.
- After the merge: `pidgey-client@0.3.0` is published on npm (before #409 can be released).

## Solution

- The value is built from the `VERSION` constant: `pidgey-client-node/<VERSION>`, or `<application> pidgey-client-node/<VERSION>`. It is resolved once with the rest of the configuration (`lib/config.js`) and sent on every attempt, retries included.
- `application` is documented in the constructor JSDoc, so the published type declarations carry it.
- The library's product cannot be disabled or replaced.

### The `application` value

- Valid: one `name/version` product, at most 100 characters in total, where `name` and `version` are each a non-empty HTTP token (RFC 9110 `tchar`: letters, digits and ``!#$%&'*+-.^_`|~``), separated by exactly one `/`.
- `undefined` means the option is absent. Anything else that does not match throws `CLIENT_CONFIGURATION` in the constructor, before any request: `null`, a non-string, an empty string, leading or trailing whitespace (nothing is trimmed), spaces, several products, comments, control characters and non-ASCII characters.
- The version does not have to be `N.N.N`: the server's version rule is for reading the log, not for accepting the option.
- No product name is reserved: the header is diagnostic only, and the CLI passes `pidgey-cli/<version>`.
- The error message states the rule and does not echo the value.

### Security

- The strict grammar rules out header injection through `application`.
- The value is sent to the server and logged there, so the docs say not to put secrets or personal data in it.

### Backward compatibility

Additive: a new optional option, and `User-Agent` changes from `node` to `pidgey-client-node/<VERSION>`. No server requirement: older servers ignore both.

### Testing

Jasmine, keeping the 100 % coverage threshold:

- the header on a request, without and with `application`, and on a retried attempt;
- valid values, including exactly 100 characters;
- invalid values: each case listed above, and 101 characters.

No new integration spec.

### Release

- The version is `0.3.0`, bumped with `scripts/bump-version.sh nodejs-client 0.3.0`. The minor bump follows the spec hub, although the `0.x` [versioning rules](docs/agents/clients.md#versioning) would give an additive change a patch.
- The changelog entry under `0.3.0` also covers the change already listed as Unreleased (`possiblySent`, #300).
- Update `docs/agents/clients/nodejs.md` and the usage guide under `docs/guides/pidgey-nodejs/` in the same PR. Folding and removing the spec is not part of this issue.
- After the merge, the maintainer pushes the `pidgey-client-v0.3.0` tag, and CI publishes to npm. The PR does not push tags.
