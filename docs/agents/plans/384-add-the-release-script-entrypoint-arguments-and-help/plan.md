# Plan: Add the release script entrypoint, arguments and help

Issue: [384-add-the-release-script-entrypoint-arguments-and-help.md](../../issues/384-add-the-release-script-entrypoint-arguments-and-help.md)

## Overview
Add `scripts/release.sh` with argument parsing, usage and validation only, and record the repeated-flag error in the spec.

Spec: [Release Script (spec)](docs/agents/specs/release-script.md)
Spec revision: `sha256:cb9e9109315e3a2a199cc1d3290ab8cebf1423c78562512b4e276ae21a803a36`
The spec wins on technical detail; the issue on scope.

## Agents involved

- [infra](infra.md)
- [product-owner](product-owner.md)

## Shared contracts

A repeated target flag writes `<flag> given more than once. See --help.` to stderr and exits `2`, where `<flag>` is `--project`, `--cli` or `--nodejs-client`. The script and the hub's "Validation errors" table use exactly this text.
