# Infra Plan: Allow npm client publishing with NPM_TOKEN as well as OIDC trusted publishing

Main plan: [plan.md](plan.md)

## Overview
Add a token mode to the npm publish script, selected by the presence of a non-empty `NPM_TOKEN`
(the `pidgey-npm` context is where the maintainer adds or removes it). OIDC mode is unchanged.
Every gate before the publish (tag, reference pack, byte comparison, `pack-files.txt`,
already-published no-op, CLI floor wait) and after it (wait until npm serves the version) is
shared by both modes.

## Context
Today the script fails at start when `NPM_TOKEN` is set and publishes only with a CircleCI OIDC
ID token. OIDC is not configured yet (`trust_setup.sh` identifiers are empty), so no release is
possible. The maintainer wants to choose between a token and OIDC.

## Steps

- [01 — Token mode in release_publish.sh](infra/01-token-mode-in-release-publish.md)
- [02 — Release script tests for both modes](infra/02-release-script-tests.md)
- [03 — Deployment docs for both modes](infra/03-deployment-docs.md)

## CI Checks
- `clients/scripts`: `clients/scripts/checks.sh` or `make clients-checks` (CI job: `clients_checks`), which runs `clients/scripts/test/release_scripts_test.sh` last.

## Notes
- No change to `.circleci/config.yml`: `publish_client`/`publish_cli` already attach `pidgey-npm`; `pack_client`/`pack_cli` have no context, so the token never reaches the job that runs third-party code.
- Never print the token, never enable shell tracing, and never write the token value to disk: the npmrc holds the literal string `${NPM_TOKEN}`, which npm expands from the environment of the `npm publish` command.
- `trust_setup.sh` and the OIDC flow itself are out of scope; the manual emergency path is unchanged.
- Bonus to mention in the docs: token mode lets CI publish the first `pidgey-cli` version, which OIDC cannot (a trusted publisher needs an existing package).
