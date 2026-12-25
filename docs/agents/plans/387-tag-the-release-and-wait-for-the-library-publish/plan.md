# Plan: Tag the release and wait for the library publish

Issue: [387-tag-the-release-and-wait-for-the-library-publish.md](../issues/387-tag-the-release-and-wait-for-the-library-publish.md)

## Overview
`scripts/release.sh` tags the green merge commit per target, waits for `pidgey-client` on npm before pushing the CLI tag, and resumes a merged release PR whose tags are missing. The resume and tagging refinements are then recorded in the spec hub.

Spec: [Release Script (spec)](docs/agents/specs/release-script.md)
Spec revision: `sha256:aa9ecd742aae4adc75a99773b0ad5535465c02d0b761b81f5c5a9e70c1f3ab67`
The spec wins on technical detail; the issue on scope.

## Agents involved

- [infra](infra.md)
- [product-owner](product-owner.md)

## Shared contracts

The behaviour `infra` implements and `product-owner` records in the hub is the one in the issue's `Resume of a merged release PR`, `Tagging details` and `npm wait` sections. If `infra` has to change any of it while implementing, the hub update follows the script.
