# Infra Plan: Add release preflight, resume, bump, commit and push

Issue: [385-add-release-preflight-resume-bump-commit-and-push.md](../../issues/385-add-release-preflight-resume-bump-commit-and-push.md)

## Overview
New files under `scripts/release/`, wired into the placeholder entrypoint from #384.

## Context
`scripts/release.sh` only parses arguments today (`parse_args` in `scripts/release/args.sh` sets `TARGETS`, `RELEASE_*`, `*_VERSION`, `ASSUME_YES`, `DRY_RUN`).

Spec: [Release Script (spec)](docs/agents/specs/release-script.md)
Spec revision: `sha256:a323ca9b0fffb8f3eece5053066460533a695bc787ec632862753ac79ec0168b`
The spec wins on technical detail; the issue on scope.

## Steps

- [01 — Preflight and resume detection](infra/01-preflight-and-resume.md)
- [02 — Branch, bump, commit and push](infra/02-branch-bump-push.md)
- [03 — Wire the entrypoint and verify](infra/03-entrypoint-and-verify.md)

## CI Checks
No CI job covers `scripts/`. Run locally: `shellcheck -x scripts/release.sh scripts/release/*.sh`.

## Notes
- Every failure here exits `1`; argument errors keep exit `2`. Exit codes `3` to `6` belong to #386 and #387.
- The scripts must work with macOS bash 3.2: no `mapfile`, no associative arrays.
- Run every git command with `git -C "$ROOT"`, and `gh` from `$ROOT`.
- Out of scope: the runbook (#381) and any change to `scripts/bump-version.sh`.
