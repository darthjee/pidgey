# Plan: Add a python-client target to scripts/bump-version.sh

Issue: [430-add-a-python-client-target-to-scripts-bump-version-sh.md](../../issues/430-add-a-python-client-target-to-scripts-bump-version-sh.md)

## Overview
Add a `python-client` target to `scripts/bump-version.sh`, following the shape of the other
targets (a sourced script, checks before writes). Then update the docs that say the script does not
cover the Python client or that list its targets.

## Agents involved

- [infra](infra.md)
- [product-owner](product-owner.md)
- [architect](architect.md)

## Shared contracts

- Command: `scripts/bump-version.sh python-client [X.Y.Z]`, implemented in
  `scripts/bump-version/python-client.sh`.
- It updates `clients/python/pyproject.toml` (`version`),
  `clients/python/src/pidgey_client/_version.py` (`__version__`) and
  `clients/python/CHANGELOG.md` (`## X.Y.Z` heading under `## Unreleased`; an existing
  `## X.Y.Z`, dated or not, is left as is). Nothing else (no lockfile or file lists).
- Without a version: next patch of the current `pyproject.toml` version.
- `scripts/release.sh` is unchanged and still does not handle the Python client.
