# Plan: Send the CLI version in User-Agent and release it

Issue: [409-send-the-cli-version-in-user-agent-and-release-it.md](../../issues/409-send-the-cli-version-in-user-agent-and-release-it.md)

## Overview
The CLI identifies itself through the library's `application` option, then is prepared for the `0.3.0` release.

## Context
The server logs the client type and version from `User-Agent`. The Node.js library `0.3.0` (#408, already in `clients/nodejs/`) has the `application` option; the CLI consumes it from `file:../nodejs`.

Spec: [Client version logging](docs/agents/specs/client-version-logging.md)
Spec revision: `sha256:75acf950b1e2b00f4179be2f808524a18b34fc971a7fec08629960601263cf0c`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Send the application product
In `run.js`'s `send()`, add `application: `pidgey-cli/${VERSION}`` to the options given to `createClient` (`VERSION` is already imported). Update the `builds the client from the credentials and the flags` expectation in `run_spec.js`, and add a subprocess case in `Pidgey_spec.js` asserting that the request received by `TestServer` has `user-agent` equal to `pidgey-cli/<version> pidgey-client-node/<library version>`.

Relies on: [CLI](../../specs/client-version-logging.md#cli), [Testing](../../specs/client-version-logging.md#testing)

### Step 2 — Bump to 0.3.0 and document
Run `scripts/bump-version.sh cli 0.3.0` (`package.json`, `version.js`, changelog heading). Do not edit the library dependency: it stays `file:../nodejs`, and `pack_cli.sh` derives the floor `^0.3.0`.

Write the changelog `## 0.3.0` entry:
- `User-Agent: pidgey-cli/<version> pidgey-client-node/<version>` is sent with every request;
- it requires `pidgey-client` `^0.3.0`;
- through that library, some `5xx` failures now also print `pidgey: the message was possibly sent` (see the library's `0.3.0` changelog for the exact cases).

Add a short note about the header to the CLI README. In `docs/agents/clients/cli.md`, describe the header and fix the outdated `Version` row of the Package table.

Relies on: [Releases and compatibility](../../specs/client-version-logging.md#releases-and-compatibility)

## Files to Change
- `clients/cli/cli/run.js` — pass `application`
- `clients/cli/specs/cli/run_spec.js` — expect `application`
- `clients/cli/specs/bin/Pidgey_spec.js` — assert the `User-Agent` on the wire
- `clients/cli/package.json`, `clients/cli/cli/version.js` — `0.3.0`
- `clients/cli/CHANGELOG.md` — `0.3.0` entry
- `clients/cli/README.md` — mention the header
- `docs/agents/clients/cli.md` — header and version

## CI Checks
- `clients/cli`: `docker compose run --rm clients clients/scripts/checks.sh` (CI job: `clients_checks`)

## Notes
- The pull request ends at the version bump and changelog. No tag is pushed by the implementation.
- Owner steps after the merge: push `pidgey-client-v0.3.0` (not on npm yet), then `pidgey-cli-v0.3.0`. The CLI publish job waits for the library floor on npm.
- No new CLI guide under `docs/guides/`.
