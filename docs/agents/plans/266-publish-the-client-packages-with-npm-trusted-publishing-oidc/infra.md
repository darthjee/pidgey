# Infra Plan: Publish the client packages with npm trusted publishing (OIDC)

Main plan: [plan.md](plan.md)

## Shared contracts

All of [plan.md § Shared contracts](plan.md#shared-contracts): infra produces the executor, `release_publish.sh`, `trust_setup.sh` and the tests exactly as specified there; product-owner documents them.

## Steps

- [01 — Move the client-release executor to Node 24, pinned by digest](infra/01-move-client-release-executor.md)
- [02 — Publish with the OIDC ID token in release_publish.sh](infra/02-oidc-in-release-publish.md)
- [03 — Add trust_setup.sh](infra/03-add-trust-setup.md)
- [04 — Add the release script tests to the client checks](infra/04-add-release-script-tests.md)
- [05 — Verify](infra/05-verify.md)

## CI Checks

- `clients/`: `make clients-checks` (CI job: `clients_checks`, matrix `cimg/node:22.12.0` and `darthjee/circleci_node:0.2.1`)
- `.circleci/config.yml`: `circleci config validate` if the CLI is available; otherwise the pipeline of the PR.

## Notes

- Never enable shell tracing in a release script; never print the ID token.
- The real OIDC path cannot run in the PR: `publish_*` only run on client tags. It is first exercised at the next release.
- To confirm when implementing (record the outcome in the PR): `circleci run oidc get` is available in Docker-executor jobs that use a context, and an empty `pidgey-npm` context still gets OIDC tokens.
