# Plan: Add a --python-client target to scripts/release.sh

Issue: [431-add-a-python-client-target-to-scripts-release-sh.md](../issues/431-add-a-python-client-target-to-scripts-release-sh.md)

## Overview
`scripts/release.sh` gets a fourth target, `python-client`, covering arguments, branch summary,
resume, tag and GitHub release. The as-built docs then name the script as the primary release
path for the Python client, with the manual steps as fallback.

## Agents involved

- [infra](infra.md)
- [architect](architect.md)
- [product-owner](product-owner.md)

## Shared contracts

The exact strings (flag, usage, release order, branch, tag, errors) are in
[infra.md](infra.md#shared-contracts). In short: `--python-client [X.Y.Z]`; release order
`project`, `nodejs-client`, `python-client`, `cli`; tag `pidgey-client-python-vX.Y.Z`; a resolved
version already tagged on `origin` is refused, outside a resume, before anything is pushed.
