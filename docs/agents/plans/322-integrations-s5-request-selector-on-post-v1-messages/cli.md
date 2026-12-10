# Cli Plan: Integrations S5: request selector on POST /v1/messages

Main plan: [plan.md](plan.md)

## Shared contracts

- **Relies on** `pidgey-client` accepting `integration` as a message field (nodejs agent), consumed through `file:../nodejs`.
- **Produces** the `--integration <slug>` flag, passed through as the message's `integration`. There is no `PIDGEY_INTEGRATION` environment variable. `UNKNOWN_INTEGRATION` exits `1` (`EXIT.FAILURE`, the existing mapping for API errors).
- No version bump. A `## Unreleased` changelog entry.

## Implementation Steps

### Step 1 — The `--integration` flag

- `cli/Arguments.js`: add `integration: { type: 'string' }` to the parse options, add `integration` (`string | undefined`) to the parsed-arguments typedef, and add the usage line `  --integration <slug>      Integration to send through (one of the token's linked integrations).` after `--html`. Do not read any environment variable for it.
- `cli/run.js`: include `integration` in the message only when the flag was given, as `{ to, subject, ...body, ...(args.integration === undefined ? {} : { integration: args.integration }) }`. An empty `--integration ""` is passed as `""` so the server answers `400`. That is the unset-variable case the spec warns about, so it must not be dropped.
- Specs:
  - `Arguments_spec.js`: the flag is parsed, is absent by default, is in the usage text, and `PIDGEY_INTEGRATION` in the environment is ignored;
  - `run_spec.js`: the message carries `integration` when the flag is given, has no `integration` key without it, and keeps `""` as `""`;
  - `ExitCode_spec.js`: a `PidgeyError` with code `UNKNOWN_INTEGRATION` maps to `1`.

### Step 2 — Integration spec, changelog, README

- `specs/integration/Send_spec.js`: `--integration default` sends successfully, and `--integration no-such-integration` exits `1` with `UNKNOWN_INTEGRATION` in the output.
- `CHANGELOG.md`, under `## Unreleased` → `### Added`: the `--integration <slug>` flag, which requires a `pidgey-client` with the `integration` field and a Pidgey server with integration-selector support (#322). The release PR raises the library floor, so do not touch the `pidgey-client` range here, since it is `file:../nodejs` in the repo.
- `README.md`: document the flag.

## Files to Change

- `clients/cli/cli/Arguments.js`: the flag, the typedef and the usage line.
- `clients/cli/cli/run.js`: pass-through.
- `clients/cli/specs/cli/Arguments_spec.js`, `run_spec.js`, `ExitCode_spec.js`.
- `clients/cli/specs/integration/Send_spec.js`.
- `clients/cli/CHANGELOG.md`, `clients/cli/README.md`.

## CI Checks

- `clients/`: `make clients-checks` and `make clients-integration`.
