# Infra Plan: Open, poll and merge the release PR

Main plan: [plan.md](plan.md)

## Overview
Add the PR, merge and `main` wait steps under `scripts/release/`, and amend the hub with the Codacy exception.

## Context
`scripts/release.sh` stops with "not implemented" in two places: the end of `main`, and `resume_open_pr` (`scripts/release/resume.sh`) on a matching open PR. A real PR's `statusCheckRollup` mixes CircleCI status contexts, the CircleCI `main` check run, GitGuardian and three `Codacy ...` check runs.

Spec: [Release Script (spec)](docs/agents/specs/release-script.md)
Spec revision: `sha256:a323ca9b0fffb8f3eece5053066460533a695bc787ec632862753ac79ec0168b`
The spec wins on technical detail; the issue on scope.

## Steps

- [01 — Amend the hub](infra/01-amend-the-hub.md)
- [02 — Classify checks, open and poll the PR](infra/02-open-and-poll-the-pr.md)
- [03 — Confirm, merge and wait for main](infra/03-merge-and-wait-for-main.md)
- [04 — Wire the entrypoint and resume](infra/04-wire-entrypoint-and-resume.md)

## CI Checks
No CircleCI job covers `scripts/release*`. Run locally:
- `shellcheck -x scripts/release.sh scripts/release/*.sh`

## Notes
- The scripts must work with macOS bash 3.2, and use `gh`'s built-in `--jq` (no `jq` dependency).
- Step 01 changes the hub, so its revision will differ from the one stamped above. That drift is expected.
- Use repo-relative paths for spec links in plan files (the spec preflight rejects `../../specs/...`).
- No real PR or merge may be created while testing; the full flow is only proven by a real release.
