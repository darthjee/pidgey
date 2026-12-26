# Plan: Send the Node.js library version in User-Agent and release it

Issue: [408-send-the-node-js-library-version-in-user-agent-and-release-it.md](../../issues/408-send-the-node-js-library-version-in-user-agent-and-release-it.md)

## Overview

`pidgey-client` always sends `User-Agent: pidgey-client-node/<VERSION>`, gains a validated `application` option that precedes that product, and is bumped to `0.3.0`. `nodejs` changes the library, its specs and its guide; `product-owner` updates the as-built library doc.

Spec: [Client version logging](docs/agents/specs/client-version-logging.md)
Spec revision: `sha256:75acf950b1e2b00f4179be2f808524a18b34fc971a7fec08629960601263cf0c`
The spec wins on technical detail; the issue on scope.

## Agents involved

- [nodejs](nodejs.md)
- [product-owner](product-owner.md)

## Shared contracts

- **Header:** `User-Agent: pidgey-client-node/<VERSION>`, or `<application> pidgey-client-node/<VERSION>` (one space), on every attempt, retries included.
- **Option:** `application`, optional, a string. `undefined` means absent.
- **Valid value:** at most 100 characters and matching ``^[!#$%&'*+\-.^_`|~0-9A-Za-z]+/[!#$%&'*+\-.^_`|~0-9A-Za-z]+$``. Nothing is trimmed, no product name is reserved, and the version need not be `N.N.N`.
- **Invalid value** (including `null` and non-strings): the constructor throws `PidgeyError` with code `CLIENT_CONFIGURATION` and `possiblySent: false`; the message states the rule and does not echo the value.
- **Release:** `pidgey-client` `0.3.0`. The CLI passing `application` is #409, not part of this plan.
