# product-owner Plan: Fold the client version logging spec into the docs

Main plan: [plan.md](plan.md)

## Overview
The implementation issues already wrote the spec's durable content into the as-built docs, and
it matched the code when this plan was written. The fold adds the provenance footers, fills any
gap without duplicating text, and removes the spec.

## Context
Fold issue of epic #401. The order is fixed by
[specs.md](../../specs.md#pipeline-specs): preflight, destinations, then removal last, all in one
PR.

Spec: [Client version logging](docs/agents/specs/client-version-logging.md)
Spec revision: `sha256:75acf950b1e2b00f4179be2f808524a18b34fc971a7fec08629960601263cf0c`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Preflight and fold into the destinations
Run `spec_fold_check` (`<repo> docs/agents/specs/client-version-logging.md 404`) before any edit
and stop if it refuses.

Compare each destination with its hub section. Add only what is missing. Where the as-built text
says more than the spec (for example `userAgent` being `""` when sent empty), keep it. Then end
each section below with this footer, once, after its last subsection:

> Folded from spec `docs/agents/specs/client-version-logging.md` by #404.

- `api/endpoints/sending.md`: end of "Send-request log line", after "Reading the `User-Agent`"
  and before `## Edge cases`.
- `clients/nodejs.md`: end of "Application product", before the `send(...)` heading. The
  `User-Agent` bullet under `send` stays as it is.
- `clients/cli.md`: end of "User-Agent", before "Exit codes".
- `clients/python.md`: end of "Client identification".

Relies on: [Log line](../../specs/client-version-logging.md#log-line),
[Where the line is written](../../specs/client-version-logging.md#where-the-line-is-written),
[Reading the User-Agent](../../specs/client-version-logging.md#reading-the-user-agent),
[Node.js library](../../specs/client-version-logging.md#nodejs-library),
[CLI](../../specs/client-version-logging.md#cli),
[Python library](../../specs/client-version-logging.md#python-library).

### Step 2 — Remove the spec and verify
Delete `docs/agents/specs/client-version-logging.md` and its row in the `## Specs` table of
`docs/agents/specs.md`, leaving the `python-client` row. Do not edit historical issues or plans,
even where their links to the hub stop resolving. Then run `spec_fold_check` with `--verify` on
the working tree.

Relies on: [Fold map](../../specs/client-version-logging.md#fold-map).

## Files to Change
- `docs/agents/api/endpoints/sending.md` — footer.
- `docs/agents/clients/nodejs.md` — footer.
- `docs/agents/clients/cli.md` — footer.
- `docs/agents/clients/python.md` — footer.
- `docs/agents/specs/client-version-logging.md` — deleted.
- `docs/agents/specs.md` — row removed.

## Notes
- The relative links to the spec in this plan stop resolving once the spec is deleted. That is
  expected.
- npm still has `0.2.0` of `pidgey-client` and `pidgey-cli`; `0.3.0` is not published. This does
  not block the fold, since the release section of the hub is mapped to `drop`.
