# product-owner Plan: Fold the Python client specs into the as-built docs

Main plan: [plan.md](plan.md)

## Shared contracts
Create the anchors listed in the main plan and report where the release mechanism content landed.

## Implementation Steps

### Step 1 — Fold
Compare each file of `docs/agents/specs/python-client{.md,/}` with the code and the as-built
docs. Move what is still true and missing into `docs/agents/clients/python.md` (or new files
under `docs/agents/clients/`) and `docs/agents/clients.md` (folder table, stack, checks,
testing, CI, releases, versioning, owners, "Other languages" non-goal). Do not copy history,
rejected-alternative noise or anything no longer true. State that `0.1.0` is not on PyPI or
TestPyPI (no tag pushed; only the `0.0.0` placeholder), and keep what is needed to publish it.
Content that belongs to `deployment/` is reported to `architect`.

### Step 2 — Remove the specs
Delete the spec files and their row in `docs/agents/specs.md`, and repoint every link to them in
the files you own.

## Files to Change
- `docs/agents/clients.md`, `docs/agents/clients/*.md` — folded content
- `docs/agents/specs.md`, `docs/agents/specs/python-client{.md,/}` — removal
