# Issue: Fold the client version logging spec into the docs

**Spec hub:** [docs/agents/specs/client-version-logging.md](docs/agents/specs/client-version-logging.md)

## Description
This is the fold issue for the spec of epic #401, which adds one application log line per `POST /v1/messages` request with the client type and version, sent by the clients in `User-Agent`. It moves the spec's durable content into `docs/agents` and removes the spec. The spec hub is the path in this issue's `**Spec hub:**` pointer.

## Problem
The implementation issues (#406, #407, #408, #409) are closed and the hub is `Ready`, but the temporary spec and its row in `docs/agents/specs.md` still exist. The implementation issues already wrote most of the durable content into the as-built docs, without provenance footers.

## Expected Behavior
- The as-built docs are the only source for client version logging.
- Every destination in the `## Fold map` carries its provenance footer.
- No spec file and no `docs/agents/specs.md` row for the hub remain.

## Solution
Follow the fold step order in `docs/agents/specs.md#pipeline-specs`:

1. Run the `spec_fold_check` preflight before editing anything. Do not proceed while it refuses.
2. For each destination of the `## Fold map`, compare the existing text with the spec. Add only what is missing; do not rewrite or duplicate what is there. Where the two differ on a detail, keep the as-built behaviour, checked against the code. End each section that received the content with ``> Folded from spec `<hub path>` by #404.``:
   - `docs/agents/api/endpoints/sending.md`: the "Send-request log line" section, including "Reading the `User-Agent`" (hub: Log line, Where the line is written, Reading the `User-Agent`);
   - `docs/agents/clients/nodejs.md`: the `User-Agent` and `application` option content (hub: Node.js library);
   - `docs/agents/clients/cli.md`: "User-Agent" (hub: CLI);
   - `docs/agents/clients/python.md`: "Client identification" (hub: Python library).
3. Remove `docs/agents/specs/client-version-logging.md` and its row in `docs/agents/specs.md`, last, in the same PR.

Never rewrite historical issues. A re-run with the same map changes nothing and never duplicates folded content or a footer.

## Acceptance criteria
- `spec_fold_check` passes before the edits, and `spec_fold_check --verify` passes on the PR.
- Every destination in the `## Fold map` carries its provenance footer.
- No spec file and no `docs/agents/specs.md` row for the hub remain.

## Out of scope
- Code changes.
- Publishing the `0.3.0` releases of `pidgey-client` and `pidgey-cli`: the hub's release section is mapped to `drop`.

## Benefits
One up-to-date description of the feature, with a trace back to the spec.
