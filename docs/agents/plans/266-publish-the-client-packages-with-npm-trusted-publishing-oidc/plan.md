# Plan: Publish the client packages with npm trusted publishing (OIDC)

Issue: [266-publish-the-client-packages-with-npm-trusted-publishing-oidc.md](../../issues/266-publish-the-client-packages-with-npm-trusted-publishing-oidc.md)

## Overview

Replace the never-set-up `NPM_TOKEN` path of the client publish jobs with npm trusted publishing (OIDC) from CircleCI. The `client-release` executor moves to `cimg/node:24.22.3` pinned by digest (npm 11.19.1). `release_publish.sh` fetches a CircleCI OIDC ID token right before `npm publish` and passes it only to that command. A new `trust_setup.sh` configures the trusted publishers of both packages. Committed shell tests cover both scripts in `clients_checks`. The deployment and client docs describe the new mechanism. The issue is done when the PR merges; the first real CI publish happens at the next release, by hand-run checklist.

## Agents involved

- [infra](infra.md): `.circleci/config.yml`, `clients/scripts/` (scripts, tests, `checks.sh`).
- [product-owner](product-owner.md): `docs/agents/` (deployment docs, known gaps, client and packaging docs).

`security` reviews the PR against the issue's "Performance and security" section (read-only, no plan file).

## Shared contracts

**Executor**

- `client-release` executor image: `cimg/node:24.22.3@sha256:fd58086d53f0713edf07da6e57b383fd386f6199ea82ad546fd4debbf3604b3d` (multi-arch index digest from Docker Hub, read 2026-11-30; re-check when implementing). Node 24.22.3, npm 11.19.1. Shared by `pack_package` and `publish_package`.
- `clients_checks` keeps `cimg/node:22.12.0` and `darthjee/circleci_node:0.2.1`.

**`clients/scripts/release_publish.sh`**

- Usage unchanged: `release_publish.sh [--dry-run] <tag> <tarball>`.
- Real publish: fails at the start, before packing, when `NPM_TOKEN` is set and non-empty, with `Release publish failed: NPM_TOKEN is set: remove it from the pidgey-npm context`. `--dry-run` does not check it.
- Order: tag gate → copy/extract → reference pack → file list → byte comparison → already-published check (no-op exit 0) → CLI floor wait → **ID token fetch** → `npm publish` → wait for npm.
- ID token: `circleci run oidc get --claims '{"aud":"npm:registry.npmjs.org"}'`, captured into a local (non-exported) variable. Fails with a clear message when `circleci` is not on `PATH`, exits non-zero, or prints nothing. Never printed.
- Publish: `NPM_ID_TOKEN="$id_token" NPM_CONFIG_USERCONFIG="${WORK}/npmrc" npm publish "$REFERENCE" --access public --ignore-scripts --registry "$REGISTRY"`, where `${WORK}/npmrc` is an **empty** file. No `_authToken` line anywhere.
- On `npm publish` failure: prints `Release publish failed: npm publish failed for <name>@<version>. If npm reported an auth error (E401/E403/ENEEDAUTH), the OIDC exchange was rejected: check the trusted publisher of <name> (organization, project, pipeline definition, pidgey-npm context) with npm trust list <name>`, exits non-zero. No retry, no `--loglevel verbose`.
- Header comment updated (OIDC instead of `NPM_TOKEN`; no `--provenance` because npm skips it on CircleCI).

**`clients/scripts/trust_setup.sh`** (new)

- Run by hand by the maintainer (npm ≥ 11.15, logged in, 2FA), never in CI. No arguments.
- Constants at the top: `ORG_ID`, `PROJECT_ID`, `PIPELINE_DEFINITION_ID`, `CONTEXT_ID` (the `pidgey-npm` context), `VCS_ORIGIN=github/darthjee/pidgey`, `PACKAGES="pidgey-client pidgey-cli"`. The UUIDs are committed; until the maintainer supplies them they hold an empty value and the script fails with `<NAME> is not set in trust_setup.sh`.
- Per package: `npm trust list <pkg> --json`; if a configuration exists, fail for that package with the `npm trust revoke --id <id> <pkg>` command to run by hand, create nothing; otherwise `npm trust circleci <pkg> --org-id … --project-id … --pipeline-definition-id … --vcs-origin github/darthjee/pidgey --context-id … --allow-publish --yes`, then `npm trust list <pkg>`. Never `--allow-stage-publish`.

**Tests**

- `clients/scripts/test/release_scripts_test.sh`, called at the end of `clients/scripts/checks.sh`. Stub `npm`, `circleci` (and nothing else) on `PATH`, recording calls; scenarios in [infra/04-add-release-script-tests.md](infra/04-add-release-script-tests.md).

**`pidgey-npm` context**

- Holds **no variable**. Kept as the trusted publisher's `--context-id` and the publish gate, with its project restriction and expression restriction unchanged.
