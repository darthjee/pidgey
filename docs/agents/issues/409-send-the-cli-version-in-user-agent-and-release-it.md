# Issue: Send the CLI version in User-Agent and release it

**Spec hub:** [docs/agents/specs/client-version-logging.md](docs/agents/specs/client-version-logging.md)

## Description
The server logs the client type and version of each send request from `User-Agent`. The CLI sends requests through the Node.js library, so it needs the library's `application` option to identify itself.

This issue implements part of the spec for #403. The spec hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [CLI](docs/agents/specs/client-version-logging.md#cli)

## Problem
The CLI does not identify itself, so the server cannot tell a CLI send from a direct use of the Node.js library.

## Expected Behavior
- The CLI sends `User-Agent: pidgey-cli/<version> pidgey-client-node/<version>`.
- Jasmine covers that value.

## Solution
- Pass `application: 'pidgey-cli/<version>'` to the library.
- Bump `pidgey-cli` to `0.3.0`, a minor release. The packed library floor is derived from `clients/nodejs/package.json` (`0.3.0`), so it is not edited by hand.
- Update `clients/cli/README.md`, `clients/cli/CHANGELOG.md` and `docs/agents/clients/cli.md`. No new CLI guide under `docs/guides/`.
- In the changelog, also note a change CLI users get from library `0.3.0`: some `5xx` failures now print "the message was possibly sent".

**Scope:** the pull request ends at the version bump and changelog. Publishing is done by the owner after the merge, by pushing tags.

**Release prerequisite:** #408 is closed, but `pidgey-client` `0.3.0` is not on npm yet (no `pidgey-client-v0.3.0` tag). It blocks only the CLI release, not the implementation, which uses the library from `file:../nodejs`.

**Owner steps after the merge:**
1. Push the `pidgey-client-v0.3.0` tag, if not done yet.
2. Push the `pidgey-cli-v0.3.0` tag.

## Benefits
Failures in the production logs can be traced to the CLI and its version.
