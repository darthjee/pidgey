# Product Owner Plan: Write the scripts/release spec for epic #378

Main plan: [plan.md](plan.md)

## Shared contracts

None — this is a single-owner plan with no other agent involved.

Spec: [Release Script (spec)](docs/agents/specs/release-script.md)

Spec revision: `sha256:e34441fa283e1eeb8dfa3b530b3b1e5ce4dafe0e22d866d68afa5beb466f40c5`

The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Create the hub `docs/agents/specs/release-script.md`

Relies on: the hub's own [Context & scope](../../specs/release-script.md#context--scope),
[CLI reference](../../specs/release-script.md#cli-reference),
[Release flow](../../specs/release-script.md#release-flow),
[Tagging](../../specs/release-script.md#tagging),
[Failure handling](../../specs/release-script.md#failure-handling),
[Testing](../../specs/release-script.md#testing) and
[Docs fold-in](../../specs/release-script.md#docs-fold-in) sections.

Done on `issue-379` (commits `39a3774`, `2b3f3ce`, `371daf4`). The hub is a single file (no
parts folder), in the style of the existing specs (`docs/agents/specs/python-client.md`,
`docs/agents/specs/integrations.md`):

- Header, right after the `# Release Script (spec)` title, as the bullet-list fields
  `docs/agents/specs.md`'s "Pipeline specs" convention requires:

  ```markdown
  - **Status:** Ready
  - **Origin:** #379
  - **Folded by:** #381
  ```

  `Folded by` names #381 literally: the issue's own `## Expected Behavior` says "never a
  literal issue number — it isn't known yet", but the epic #378 split already created the fold
  issue (#381) before this plan was written, so the number is known, and the pipeline-spec
  convention in `docs/agents/specs.md` requires the literal number once that is true.
- No `## Parts` heading: the installed `arcanum` version's spec resolver rejects any part
  link on a single-file hub as invalid (confirmed against the preflight failure it produced:
  `spec not ready: invalid ...; the part link "#context--scope" is not allowed`). The issue's
  `## Expected Behavior` asks for a `## Parts` anchor list, but that is exactly the mismatch
  the "already being fixed in arcanum" note refers to — in its place, a plain sentence right
  under the header cross-references the hub's own `##` sections by name.
- One `##` section per part from the issue's `## Solution`: Context & scope (with the
  Alternatives considered sub-section), CLI reference (with its Validation errors table),
  Release flow, Tagging, Failure handling, Testing, Docs fold-in.
- Context & scope states the as-built-wins rule explicitly: "Where this spec and those
  as-built runbooks disagree on current behaviour, the as-built docs win, the same rule the
  python-client spec uses" — the issue's `## Expected Behavior` bullet the first hand-written
  draft had omitted.
- `## Fold map`, covering every hub section except `## Fold map` itself (no `## Parts` to
  cover, since the hub has none): CLI reference/Release flow/Tagging/Failure handling fold
  into `docs/agents/deployment/operations.md`'s Release / Release a client package runbooks;
  Testing drops (covered by the runbook text and the script's own `--help`); Context & scope
  and Docs fold-in drop (pipeline background and fold instructions, not durable as-built
  material).

### Step 2 — Index the hub in `docs/agents/specs.md`

Done on `issue-379` (commit `39a3774`).

- Added a `Status` column to the **Specs** table header (`| Spec | Status | Purpose |`) — the
  first use of this column in the repo.
- Added the new row: `release-script`, status `Ready`, purpose summarizing the CLI shape and
  linking the epic: "Flag-based `scripts/release` script automating branch/bump/push, PR
  open/monitor/merge, and tagging (epic #378); not built yet."
- Gave the two existing rows (`python-client`, `integrations`) a `—` in the new `Status`
  column — they predate this status model and their state is already described in their own
  `Purpose` text; nothing else in their rows changed.

## Files to Change

- `docs/agents/specs/release-script.md` — new file, the hub described in Step 1. Already
  written and pushed to `issue-379`.
- `docs/agents/specs.md` — the `Status` column and the new row from Step 2. Already written
  and pushed to `issue-379`.

## Notes

- Documentation only: no code, schema, or test change in this issue.
- This is the first spec in the repo to use the `Status`/`Fold map`/`Folded by` convention
  from the current `arcanum-split-issue` templates, and the first to exercise the spec
  resolver's single-file-hub rule (no `## Parts`). `docs/agents/architecture/spec-pipeline.md`
  is not yet a file in this repo's own docs (it ships inside the installed `arcanum` skill);
  picking it up as an as-built reference is out of scope here and left for whoever next runs
  `/arcanum-migrate`.
- The hub was first drafted by hand (outside the normal pipeline, to unblock the spec
  preflight's chicken-and-egg case — this issue is the one that creates its own declared
  spec) and then reviewed and corrected by the `architect` agent against this plan and the
  issue's `## Solution` and `## Expected Behavior` (per the issue's `## Decisions for this
  spec` table, which calls for exactly that review). No further content change is expected;
  this plan records the reviewed, final shape so implementation (opening the PR) can proceed
  from a plan that matches what is already on `issue-379`.
