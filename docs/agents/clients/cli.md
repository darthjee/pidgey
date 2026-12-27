# Command-line client (`pidgey-cli`)

The `pidgey` command, in `clients/cli/`. It is a thin layer over the library
([nodejs.md](nodejs.md)): the HTTP, the errors and the retries live in `pidgey-client`, not
here. It sends one message from the command line, with the token and the URL taken from a file
or the environment, the body from a flag or stdin, and an exit code per kind of outcome. The
stack, the Node.js version, versioning and releases of both packages are in
[clients.md](../clients.md).

**Thin layer.** The CLI parses flags, reads stdin, calls `send()` of the library and maps the
result to an exit code. It contains no HTTP code and no retry logic of its own: if a CLI change
needs to know what a status or code means, the classification belongs in the library.

## Package

| Field | Value |
| --- | --- |
| Name | `pidgey-cli` |
| Version | `0.3.0`; the history is in `CHANGELOG.md`, the publishing procedure in [Releases](../clients.md#releases). |
| Command | `pidgey`, mapped by `bin` to `bin/pidgey.js`. |
| Module system | ESM (`"type": "module"`). |
| Node.js | `engines.node` is `>=22.12.0`. |
| Published files | The `files` allowlist holds `bin/` and `cli/`; npm adds `package.json` and `README.md`. |
| Changelog | `CHANGELOG.md`, read by the release gate and not part of the published files, see [Releases](../clients.md#releases). |
| Dependencies | `pidgey-client` only, see [The dependency on the library](#the-dependency-on-the-library). No other runtime dependency. |
| Install scripts | None (`preinstall`, `install`, `postinstall`, `prepare`). |
| License | MIT. |

`yarn.lock` is committed and the install runs with `--frozen-lockfile`, so a stale lockfile
fails the checks. Argument parsing uses `node:util` `parseArgs` in strict mode: there is no
argument-parsing dependency.

## Surface

```shell
pidgey --to user@example.com --subject Hello --text 'Hi!'

printf 'Hi!' | pidgey --to user@example.com --subject Hello

PIDGEY_URL=https://pidgey.example.com PIDGEY_TOKEN=pdg_example... \
  pidgey --to user@example.com --subject Hello --html '<p>Hi!</p>'

PIDGEY_URL=https://pidgey.example.com \
  pidgey --token-file /run/secrets/pidgey_token --to user@example.com --subject Hello --text 'Hi!'

pidgey --integration billing --to user@example.com --subject Hello --text 'Hi!'
```

### Flags

| Flag | Value |
| --- | --- |
| `--to`, `--subject` | Recipient and subject. **Required**: a missing one is a parse error. |
| `--text`, `--html` | The body parts. |
| `--integration <slug>` | The integration to send through, one of the token's linked integrations. Forwarded as given. |
| `--token-file` | Path to the file holding the token. |
| `--url` | The Pidgey base URL. |
| `--idempotency-key` | Forwarded as given to `send()`; the library validates it. |
| `--retry-ambiguous` | Passed as `retryAmbiguous: true`. |
| `--allow-insecure-http` | Passed as `allowInsecureHttp: true`. |
| `--verbose` | Prints the result on success. |
| `--help`, `--version` | The usage; `pidgey-cli <version> (pidgey-client <version>)`. Both exit `0`; `--help` wins when both are given. |

The flags are parsed with `parseArgs` in strict mode. An unknown flag (`--token` included), a
repeated flag, a positional argument, a flag without its value or a missing `--to` or
`--subject` is a **parse error**. Values are forwarded as given: `--text ''` is sent, and the
CLI validates nothing, the API does.

- **Flags only, no subcommands:** v1 has exactly one operation, and subcommands can be added
  later without breaking the flags.
- A **repeated** flag (`--to a --to b`) is an error, not "last wins": it must not suggest
  multiple recipients.
- `--version` prints the **resolved** library version (its `VERSION` export), not the declared
  range: under a caret range, that is the version a bug report needs.
- `--idempotency-key` takes 1 to 255 printable ASCII characters; an invalid value is the
  library's `CLIENT_CONFIGURATION` (exit `2`), and without the flag the library generates one
  key per call. The key is never printed.
- `--integration` is the message's `integration` field
  ([request selector](../api/endpoints/sending.md#request-selector)); without the flag the field
  is not sent. There is **no `PIDGEY_INTEGRATION` variable**: the selector chooses the sender of
  one message, and a leftover variable would silently change it. `--integration ''` is sent as
  `""`, not dropped, so the API answers `400` when a script passes an unset variable instead of
  sending through another integration. An unknown slug (`UNKNOWN_INTEGRATION`) exits `1`. The
  flag requires a `pidgey-client` with the field and a Pidgey server with integration-selector
  support (#322); an older server ignores it.
- `--allow-insecure-http` has no environment variable; one can be added later without a breaking
  change. Without it, an `http://` `--url` on a non-loopback host exits `2` with the library's
  cleartext reason, which names neither the token nor the URL. With an `https://` URL the flag
  has no effect.

### Token and URL

- The token comes from `--token-file`, otherwise from `PIDGEY_TOKEN`; the URL from `--url`,
  otherwise from `PIDGEY_URL`. An empty `PIDGEY_TOKEN` counts as missing. There is no `--token`
  flag: the token is never taken from argv or stdin.
- The token file is opened with `O_NONBLOCK` and everything is checked on that one descriptor:
  it must be a regular file (a symlink to one is accepted; a FIFO, a device or a directory is
  refused before anything is read), and at most 4096 bytes are read (`4097` is refused). One
  trailing `\n` or `\r\n` is trimmed; an empty or whitespace-only token, or one still holding a
  control character, is refused. The messages name the path and the system error code, never
  the content.
- On POSIX, a file readable by group or others (`mode & 0o077`, from `fstat`) writes a warning to
  stderr (`pidgey: warning: token file '<path>' is readable by group or others`) and the send
  goes on. There is no check on `win32`.
- **Why never from argv.** Command-line arguments are readable by every local user (`ps`,
  `/proc/<pid>/cmdline`) and land in shell history; the environment is readable only by the same
  user and root. `--token` was removed before the first release, while removing it was free.
  Refusing a non-regular file keeps the token off stdin (`/dev/stdin`, a named pipe). The token
  is never read from stdin (so piping a body never exposes it), never prompted for and never
  printed.
- **Why only a warning on broad modes.** Refusing such a file (as `ssh` does for keys) was
  rejected because orchestrator-mounted secrets often carry broad modes. The mode comes from
  `fstat` on the descriptor actually read, not a separate `stat` of the path, which a swap
  between check and read could defeat.
- **Rejected:** keeping `--token` with a stderr warning (noisy, cannot be silenced, ignored in
  practice) or documented only; an interactive `/dev/tty` prompt (unfit for scripting, and it
  conflicts with "missing token is exit `2`"); a config file or keychain with `pidgey login` (a
  feature of its own); a `PIDGEY_TOKEN_FILE` variable (not needed now; it can be added later
  without a breaking change).

### Body and stdin

- With `--text` and/or `--html`, those parts are sent and stdin is not touched (`--html` alone
  sends no text part).
- With neither, stdin is the plain-text body, decoded as UTF-8 with replacement characters. A
  TTY stdin is a usage error instead of a blocking read.
- Stdin is capped at 1048576 bytes, counted before decoding; the read stops as soon as the
  input goes over, destroying stdin, and nothing is sent. Exactly 1 MiB is accepted. An
  unreadable stdin or a closed pipe is a usage error. A SIGINT while stdin is being read stops
  the read and exits `130` without sending or printing.
- The cap equals the API's request body limit of 1 MiB
  ([api/endpoints/sending.md](../api/endpoints/sending.md#size-limits)). The body sent is the JSON
  encoding of the message, which can be larger than the stdin text: a stdin under the cap whose
  JSON body goes over 1 MiB gets the API's `413 HTTP_413` (exit `1`).
- `--text` and `--html` are not capped: the shell already limits argument size. The library does
  not cap `text` or `html` either.
- A stdin that never closes (`tail -f | pidgey`) blocks forever: there is no stdin timeout, and
  the README says so.
- The cap is not configurable; a `--max-body-size` flag can be added later without a breaking
  change. **Rejected:** a library cap (it duplicates a rule the API owns); a configurable cap
  (nobody needs it yet); no cap (no protection against an endless pipe such as
  `pidgey < /dev/zero`).

### Output

- Success: stdout and stderr stay empty. With `--verbose`, one line goes to stdout: the
  `JSON.stringify` of what `send` resolves with (`status`, `smtp` and `replayed`; fields the API
  adds later are printed too).
- Failure, on stderr and in this order: `pidgey: <code>: <message>`; `pidgey: SMTP reply:
  <code> <message>` when the error has an SMTP reply; `pidgey: the message was possibly sent`
  when `possiblySent` is `true` (`ABORTED` included). Nothing else: never the message content,
  the token, the URL or the response body. A non-library error prints only
  `pidgey: unexpected error (<name>)`.
- A parse error prints `pidgey: <reason>` and then the usage text. Any other usage error prints
  only `pidgey: <reason>`: the usage text appears after a parse error only.

### User-Agent

The CLI passes `application: 'pidgey-cli/<version>'` to the library's client
([nodejs.md](nodejs.md)), so every request sends
`User-Agent: pidgey-cli/<version> pidgey-client-node/<version>`: the CLI's version, then the
library's. The server logs the client type and version from it. There is no flag or environment
variable to change or suppress it. It needs `pidgey-client` `0.3.0` or later, the floor of the
packed dependency ([The dependency on the library](#the-dependency-on-the-library)).

> Folded from spec `docs/agents/specs/client-version-logging.md` by #404.

### Exit codes

| Code | Meaning |
| --- | --- |
| `0` | Sent (or `--help`, `--version`). |
| `1` | Any `PidgeyError` except `CLIENT_CONFIGURATION`: a rejected send, the network failures included. |
| `2` | A usage error: a parse error, a token, URL or stdin problem, or `CLIENT_CONFIGURATION` from the library. |
| `130` | SIGINT. |

Separate codes let a shell script tell a rejected send from a mistyped command. Changing an exit
code, its meaning or what is printed on success is a breaking change of the CLI
([clients.md](../clients.md#what-is-breaking)).

On SIGINT, `bin/pidgey.js` aborts the controller whose signal is passed to `run`, which hands it
to `send()`; an `ABORTED` error raised while that signal is aborted exits `130`, with the
possibly-sent notice when the library says so. The handler is `once`: a second SIGINT gets
Node's default and ends the process at once. `bin/pidgey.js` never calls `process.exit()`: it
sets `process.exitCode` and the process ends by itself, without waiting on an idle keep-alive
socket.

### Source layout

| File | Role |
| --- | --- |
| `bin/pidgey.js` | The entry point: the SIGINT wiring, then `run` with the process streams, environment and signal; sets `process.exitCode`. No other logic. |
| `cli/run.js` | `run(argv, io)`: parses, resolves the credentials, reads the body, builds the client, sends, prints and returns the exit code. `io` (`env`, `stdin`, `stdout`, `stderr`, `signal`, and optional `createClient` and `platform`) is injected, so the specs call it in-process with a scripted client. |
| `cli/Arguments.js` | The usage text, the `UsageError` class (a parse error asks for the usage to be printed) and the strict parse of the command line. |
| `cli/Credentials.js` | The token and URL sources and the token file rules. |
| `cli/Body.js` | The body selection and the capped stdin read. |
| `cli/Output.js` | The `--verbose` line and the failure text. |
| `cli/ExitCode.js` | The exit codes and the mapping from what was thrown. |
| `cli/version.js` | The CLI `VERSION`, a string literal that a spec keeps equal to `package.json`. |
| `types/node.d.ts` | See [Typings](#typings). |

The CLI imports only the public exports of `pidgey-client`: never a relative `../nodejs/...`
import and never a deep import.

### Typings

`types/node.d.ts` is a minimal ambient typings shim for the few Node.js APIs the CLI uses
(`node:util` `parseArgs`, `node:fs` and `node:fs/promises` for the token file, and `process`).
It stands in for `@types/node` so that the CLI adds no dependency. The folder is excluded from
ESLint.

The shim declares Node.js only. `pidgey-client` is not declared there: it ships its own
declarations (`exports` `types` condition, see [nodejs.md](nodejs.md#types)), and the CLI's
typecheck resolves them from the `file:../nodejs` copy, which holds `dist/` because `checks.sh`
builds the library's declarations before the CLI's install
([clients.md](../clients.md#checks)). Outside `checks.sh`, run `yarn build:types` in
`clients/nodejs/` first.

**Decided in #251:** `@types/node` stays unadopted; the shim grew with the file-system APIs of
the token file instead of adding a dependency. Adopting `@types/node` remains possible later,
after a security review of the new dependency.

## Specs layout

Under `clients/cli/specs/`, mirroring the source:

- `specs/cli/Arguments_spec.js`, `Credentials_spec.js`, `Body_spec.js`, `ExitCode_spec.js`,
  `run_spec.js` and `version_spec.js`: in-process specs of the parser, the credentials, the
  body and stdin, the exit codes with the output, the command and the version constant.
  `Credentials_spec.js` is apart from `Arguments_spec.js` to keep each file under the lint's
  line limit. The unreadable token file is provoked with a symlink loop;
- `specs/bin/Pidgey_spec.js`: spawns the real `bin/pidgey.js` against the in-process server and
  covers only what an in-process spec cannot prove: the exit status and the streams, a body
  through a real pipe and its cap, the `User-Agent` on the wire, SIGINT in flight (`130`, the connection aborted), and that
  the process exits promptly after a send;
- `specs/integration/Send_spec.js`: the end-to-end spec against a real Pidgey, run by
  `yarn test:integration` only ([clients.md](../clients.md#integration));
- `specs/support/TestServer.js`: the scripted `node:http` server the subprocess spec talks to
  (not a spec).

The coverage threshold is 100 % of lines, branches, functions and statements, over `bin/` and
`cli/`. One block of `Credentials.js` is excluded with `c8 ignore`: a failing `fstat` or read on
a descriptor that just opened cannot be provoked from a spec.

## Scripts

Run from `clients/cli/`. Each one exits non-zero on failure.

| Script | Does |
| --- | --- |
| `yarn lint` | ESLint over `bin`, `cli` and `specs`. |
| `yarn typecheck` | `tsc --allowJs --checkJs --noEmit` over `bin`, `cli` and `types`: the JSDoc types are checked, nothing is emitted. |
| `yarn test` | Jasmine over `specs/` (the directories of the unit and subprocess specs, not `specs/integration/`), files named `*_spec.js`. |
| `yarn coverage` | `c8` running Jasmine over the same specs. Writes `coverage/lcov.info` and **fails below 100 %**. |
| `yarn test:integration` | Jasmine over `specs/integration/` only: `Send_spec.js` runs the real `pidgey` as a subprocess against a real Pidgey and checks the delivery in Mailpit. Skipped without the `PIDGEY_INTEGRATION_*` environment; see [clients.md](../clients.md#integration). Never part of the coverage. |

## Pack check

As for the library ([nodejs.md](nodejs.md#pack-check)): `clients/cli/pack-files.txt` is the
committed list of expected files (`README.md`, `bin/pidgey.js`, `cli/Arguments.js`,
`cli/Body.js`, `cli/Credentials.js`, `cli/ExitCode.js`, `cli/Output.js`, `cli/run.js`,
`cli/version.js`, `package.json`), compared by `checks.sh` with
`npm pack --dry-run --json`. A file added or missing fails the checks.

The check packs the committed tree, so it sees the `file:../nodejs` dependency. The packed
dependency range is asserted separately, by the smoke test below.

## The dependency on the library

The CLI depends on `pidgey-client` in two forms, and only the second is ever published:

- **Committed:** `dependencies["pidgey-client"]` is exactly `file:../nodejs`. The CLI is always
  developed and tested against the current library source, never against a published copy.
- **Packed:** the tarball carries `^<version of clients/nodejs/package.json>`, so a published
  CLI requires the library version it was built with.

`clients/scripts/pack_cli.sh <out_dir>` makes the swap. It copies `clients/cli/` (without
`node_modules` and `coverage`) to a temporary directory, rewrites the dependency there,
normalizes the file modes of the copy, runs `npm pack --ignore-scripts` there into `<out_dir>`
and prints the tarball path. The committed tree is never modified, so a failed pack cannot
leave the file dependency swapped. Why the modes: the packed bytes must not depend on the umask
of the checkout, because the publish compares two packs byte for byte. Besides the smoke test,
both release scripts pack the CLI with it ([clients.md](../clients.md#releases)). See
[clients.md](../clients.md#checks) for the checks that guard both forms.

**Why a caret range.** The CLI is a thin layer and all HTTP and retry logic lives in the
library, so library patch fixes reach CLI users without a CLI release. The library has zero
runtime dependencies and only this project publishes it, so the range pulls in nothing but its
own releases. The one added risk is that a compromised `pidgey-client` publish reaches CLI
installs without a CLI release; a pin would not protect library consumers from the same
publish, so the publishing controls remain the defence.

- **The floor is derived, never bumped by hand:** it is the library version on the branch being
  packed, read from `clients/nodejs/package.json`. A hand-edited floor was rejected (one more
  manual step that can drift).
- **On `0.x`,** `^0.1.0` means `>=0.1.0 <0.2.0`: a library minor, breaking on `0.x`, is not
  accepted and needs a CLI release that raises the floor.
- **From `1.0.0`,** the caret also accepts library minors, which are additive. A CLI release
  raises the floor when it starts using a newer library feature; a library major needs a CLI
  release.
- **Rejected ranges:** an exact pin (every library fix would need a CLI release, and npm ignores
  the CLI's lockfile for consumers, so a pin buys little reproducibility); a tilde (identical on
  `0.x`, and after `1.0` it forces a CLI release for every additive minor); lockstep versions
  (they couple two release cycles and force empty CLI releases).
- **Why a staging copy:** a committed `^0.1.0` could not install before `0.1.0` was on npm, and
  would need `yarn link` or resolutions in development and CI. A `prepack`/`postpack` hook that
  rewrites the committed file was rejected, because a failed pack leaves it dirty.
- **Release order: library first.** A release changing both packages publishes the library
  first; a CLI-only release keeps the current library version as its floor. Before a CLI
  publish, the publish job waits for the floor on npm and aborts if it never shows up
  ([deployment/pipeline.md](../deployment/pipeline.md#publish-script)); the smoke test never
  checks the registry.
- **A library patch that breaks the CLI** is fixed forward: a library patch release reverts or
  fixes it, and the bad version is deprecated ([Rollback](../clients.md#releases)). No range
  exclusions (such as `^0.1.0 !0.1.3`) and no emergency CLI pin. **No backports on `0.x`:** a
  CLI still on `^0.1.x` gets no fix made in `0.2.x`; users upgrade the CLI.

**Committed-file lint.** `checks.sh` fails when the committed dependency is anything other
than `file:../nodejs` (for example `^0.1.0`), before the CLI's own checks run.

**Fresh library copy.** Yarn copies a `file:` dependency into `node_modules` and does not
refresh it when `clients/nodejs/` changes. `checks.sh` therefore removes
`clients/cli/node_modules/pidgey-client` before the CLI's install and installs with
`--check-files`, so the CLI always runs against the current library source, also where the
`node_modules` volume persists between runs.

## Commands

| Command | Does |
| --- | --- |
| `make clients-checks` | Runs `checks.sh` in the compose `clients` service. `make tests` runs it too. |
| `docker compose run --rm clients clients/scripts/checks.sh` | The same, without `make`. |
| `docker compose run --rm clients sh -c "cd clients/cli && yarn <lint\|typecheck\|test\|coverage>"` | One script on its own. |

The one-script command needs the dependencies installed; `checks.sh` installs them. The
`clients` service and its `node_modules` volume per package are described in
[docker/compose.md](../docker/compose.md).

## CI

The CLI runs in the same job as the library: `clients_checks`, on both Node.js images
([nodejs.md](nodejs.md#ci)). Only the current-version instance uploads
`clients/cli/coverage/lcov.info` to Codacy, with the prefix `clients/cli`. After the checks,
the job asserts that the working tree is unchanged. A `pidgey-cli-v*` tag also runs the release
jobs `pack_cli` and `publish_cli` ([clients.md](../clients.md#releases)). See
[deployment/pipeline.md](../deployment/pipeline.md).
