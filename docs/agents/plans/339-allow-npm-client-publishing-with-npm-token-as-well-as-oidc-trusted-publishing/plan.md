# Plan: Allow npm client publishing with NPM_TOKEN as well as OIDC trusted publishing

Issue: [339-allow-npm-client-publishing-with-npm-token-as-well-as-oidc-trusted-publishing.md](../../issues/339-allow-npm-client-publishing-with-npm-token-as-well-as-oidc-trusted-publishing.md)

## Overview
`clients/scripts/release_publish.sh` gains a token mode: when `NPM_TOKEN` is set and not empty it
publishes with that token (through a work-directory npmrc holding only a `${NPM_TOKEN}`
reference); otherwise it keeps today's OIDC trusted publishing. The release scripts' tests and the
deployment docs are updated to describe both flows. `.circleci/config.yml` does not change.

See [infra.md](infra.md) for the full plan.
