# product-owner Plan: Split the scripts/release spec into implementation issues

Main plan: [plan.md](plan.md)

## Overview
Apply the issue's "Spec corrections" to the hub. Documentation only.

## Context
This change covers only the first of the issue's three actions. The other two (running `/arcanum-split-issue 380`, then setting the hub to `Implementing`) happen after it is merged and are not part of this implementation.

Spec: [Release Script (spec)](../../specs/release-script.md)
Spec revision: `sha256:e34441fa283e1eeb8dfa3b530b3b1e5ce4dafe0e22d866d68afa5beb466f40c5`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Amend the hub
Edit `docs/agents/specs/release-script.md`, carrying over every item of the issue's "Spec corrections", plus its testing (`shellcheck`) and security decisions:

- entrypoint `scripts/release.sh` with helpers in `scripts/release/*.sh`, and the usage lines updated to match;
- "Release flow": branch from `origin/main`, target order, branch reuse, open and merged PR resume, same-repository restriction, existing tags, green definition, `mergeable`, squash merge, wait for CI on the merge commit;
- "Tagging" and "Failure handling": timeouts, publish wait, exit codes `1`, `3`, `4`, `5`, `6`, and the "safe to re-run" text.

Keep `Status: Ready`, the hub's `##` section names and the `## Fold map` rows unchanged, and add no `## Parts` heading.

Relies on: [release-script.md](../../specs/release-script.md), sections "CLI reference", "Release flow", "Tagging", "Failure handling" and "Testing".

## Files to Change
- `docs/agents/specs/release-script.md` — the corrections above.
- `docs/agents/specs.md` — only if the row's purpose text becomes wrong; its `Status` stays `Ready`.

## Notes
- The pull request must **not** close #380: write `Refs #380`, never `Fix`, `Fixes` or `Closes`, in its title, body and commit messages. This includes the squash commit message.
- The `architect` reviews that the hub matches the issue's final body.
