# Plan: Add release preflight, resume, bump, commit and push

Issue: [385-add-release-preflight-resume-bump-commit-and-push.md](../../issues/385-add-release-preflight-resume-bump-commit-and-push.md)

## Overview
Make `scripts/release.sh` prepare the release branch: preflight, open-PR resume detection, branch, bump, commit, push and `--dry-run`.

Spec: [Release Script (spec)](docs/agents/specs/release-script.md)
Spec revision: `sha256:a323ca9b0fffb8f3eece5053066460533a695bc787ec632862753ac79ec0168b`
The spec wins on technical detail; the issue on scope.

See [infra.md](infra.md) for the full plan.
