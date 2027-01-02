# Clients

Client libraries for Pidgey's `/v1` API, kept under `clients/`. They are Bearer-token clients
of `POST /v1/messages` only; the admin UI keeps its own cookie-authenticated client layer
([frontend/layout.md](frontend/layout.md)), because mixing credentials on the admin UI's surface
would break the disjoint-credentials rule.

There are Node.js and Python clients. Why: without a client, every consumer hand-rolls the request body of `POST /v1/messages`, the
`Authorization: Bearer` header, the decoding of the success body and of the error envelope, and
the decision of whether an `SMTP_*` failure may be retried. The clients consume the API contract
as built in [api/endpoints/sending.md](api/endpoints/sending.md),
[api/conventions/errors.md](api/conventions/errors.md) and [email/failures.md](email/failures.md);
their types and contract spec come from the `/v1` OpenAPI document
([api/endpoints/openapi.md](api/endpoints/openapi.md)).

| File | Content |
| --- | --- |
| [nodejs.md](clients/nodejs.md) | The `pidgey-client` package: usage, surface (options, the cleartext rule, `send`, retry policy, `PidgeyError` and client-local codes, failure classification, forward compatibility), the generated types and the contract spec, scripts, coverage threshold, pack check, the pack smoke test, commands, CI job. |
| [cli.md](clients/cli.md) | The `pidgey-cli` package and its `pidgey` command: surface (flags, token and URL, body and stdin, output, exit codes), source and specs layout, scripts, pack check, the dependency on the library and its range rules, commands, CI. |
| [python.md](clients/python.md) | The Python `pidgey-client` package: release state, stack, modules, deviations from the Node client, versioning and breaking changes, checks, package contents, release mechanism, scripts and jobs, integration tests, commands. |
| [python-library.md](clients/python-library.md) | The behaviour of the Python library: options, `send`, timeouts, cleartext rule and TLS, errors, failure classification, retries, token secrecy, connections. |
| [python-django.md](clients/python-django.md) | The Django email backend of the Python client: settings, message mapping, sending, logging, shared client, token hygiene. |
| [new-client.md](clients/new-client.md) | The checklist for adding a client: its targets in the bump and release scripts, its release tag, and the docs of both scripts. |

The `clients/` folder:

| Path | Role | Status |
| --- | --- | --- |
| `clients/nodejs/` | The Node.js library `pidgey-client`. | Built: send, retries, errors, validation, the types generated from the OpenAPI document and the contract spec. |
| `clients/cli/` | The command-line client `pidgey-cli`. | Built: the send flags, the token file and environment, the body and capped stdin, the output, the exit codes and SIGINT. |
| `clients/python/` | The Python library `pidgey-client`, with the optional Django email backend. | Built: send, retries, errors, the generated types, the Django backend and the release chain. `0.1.0` is [not on PyPI or TestPyPI](clients/python.md#first-release-010). |
| `clients/scripts/` | Shared scripts. `checks.sh` runs the checks of every package; `pack_cli.sh` packs the CLI from a staging copy; `smoke_test.sh` is the pack smoke test; `python_checks.sh` runs the checks of the Python client; `integration.sh` runs the integration specs of the Node.js packages, with `integration_seed.mjs` and `integration_support.mjs`, and `python_integration.sh` runs the [Python integration tests](clients/python.md#integration-tests); `release_pack.sh`, `release_publish.sh` and `release_lib.sh` are the npm release scripts, `python_release_build.sh`, `python_release_publish.sh` and `python_release_lib.sh` are the [Python release scripts](clients/python.md#release-scripts), with `test/python_release_scripts_test.sh`, `python_smoke_test.sh` is the build smoke check of the Python client, `trust_setup.sh` sets up npm trusted publishing (OIDC mode) and `test/release_scripts_test.sh` tests the publish script, in token and OIDC mode, and the trust setup script ([Releases](#releases)). | Built. |

The package folders are independent: there is no workspace tooling and no `package.json` at
the repository root, so `make tests` stays the single command that runs every check. A root
workspace was rejected because it would add a root Node project competing with `make tests`.
Two packages, not one: a single package carrying the library and the `pidgey` bin was rejected,
because library consumers would install CLI code they do not use; two packages keep ownership
and releases separate.

**Names.** Both npm packages are unscoped. The unscoped name `pidgey` belongs to an unrelated
library (an event emitter with no `bin`), so only the CLI's package name differs from its
command; the command does not clash. The Python package has the same name as the npm library,
`pidgey-client` ([python.md](clients/python.md#stack)).

## Scope

Out of scope (non-goals of the clients):

- **Other languages.** Beyond Node.js and Python, a Ruby, PHP or any other client is a separate,
  future issue, living in its own folder under `clients/`.
- **Python command line and async API.** See [python.md](clients/python.md#scope).
- **Browser target.** No browser build, bundle or browser test run. The library uses no
  Node-only API beyond `fetch` and `AbortSignal`, so a later browser target needs no rewrite.
- **CLI Docker image or standalone binaries.** The CLI is distributed only as an npm package.
- **Admin API.** No organization, user, API-token or SMTP-connection management: those routes
  are cookie-session only, and the OpenAPI document covers `/v1` only.
- **Changes in consumer projects.** Wiring a client into an application happens in that
  application's repository.
- **Future message fields.** Multiple recipients, `cc`/`bcc`, `reply_to`, custom headers, `from`
  override, attachments and templates (the pending items of
  [email/message-scope.md](email/message-scope.md#pending-decisions-future-scope)). The clients
  send only the v1 fields; supporting a new API field is a client release.

Docs and examples of the clients use placeholder tokens (`pdg_example…`) and `example.com` hosts
only.

## Stack

This section and [Node.js version](#nodejs-version) are about the two Node.js packages. The
Python client's stack (Python 3.11 or later, `http.client`, zero runtime dependencies, Poetry,
ruff, mypy, pytest) is in [python.md](clients/python.md#stack).

- **Plain JavaScript, ESM only:** `"type": "module"`, an `exports` map, no CommonJS build.
  CommonJS consumers use `require(esm)` on a supported Node.js ([Node.js version](#nodejs-version)).
  There is no TypeScript source and no build step for the library code; the only build step
  emits the `.d.ts` declarations ([nodejs.md](clients/nodejs.md#types)).
- **Zero runtime dependencies** for the library: the Node.js standard library only (`fetch`,
  `AbortSignal`), so a consumer does not inherit a dependency tree. HTTP libraries (`axios`,
  `got`, `node-fetch`) were rejected.
- The CLI parses its flags with `node:util` `parseArgs` in strict mode; `commander` and `yargs`
  were rejected.
- **Tooling:** Yarn, Jasmine, `c8` for coverage (100 % threshold), ESLint 9 flat config with the
  same rules as `frontend/` ([frontend/stack.md](frontend/stack.md)), and `tsc --checkJs` for the
  JSDoc types (`yarn typecheck`, in both packages).
- **Code style:** the repository's JavaScript rules apply: files declare one module, the
  entrypoint is the only script, public exports carry accurate JSDoc.
- **Rejected:** TypeScript source (types are delivered as generated `.d.ts`); a dual ESM +
  CommonJS build (it needs a build step).

### Node.js version

Both packages declare `"engines": { "node": ">=22.12.0" }`, and their READMEs state the Node.js
22.12 minimum. The version follows the frontend images under `dockerfiles/vite_pidgey-base/`, so
every JavaScript area of the repository runs one Node.js major.

- No upper bound: newer majors are expected to work but are not tested. `engine-strict` is not
  set.
- **Why 22.12.0:** the lowest 22.x where `require(esm)` works unflagged (no experimental warning
  for modules under `node_modules`). Node.js 20 is end-of-life (April 2026) and unsupported.
- Every API the clients rely on exists on the floor:

  | API | Available since |
  | --- | --- |
  | Global `fetch` | 18 (stable in 21) |
  | `AbortSignal.timeout` | 17.3 |
  | `AbortSignal.any` | 20.3 |
  | `parseArgs` (strict mode) | 18.3 (stable in 20) |
  | `require(esm)` | 22.12.0 |

- **Images.** `darthjee/node:0.2.1` (`dockerfiles/vite_pidgey-base/`, the development version)
  runs 22.21.1; the CI image `darthjee/circleci_node:0.2.1` runs 22.14.0. The mismatch is
  accepted: both are 22.x, above the floor. The checks follow `darthjee/circleci_node` when it
  moves.
- **CI matrix.** `clients_checks` runs on the floor (`cimg/node:22.12.0`) and on the current
  version (`darthjee/circleci_node:0.2.1`); it would be one job if the two were equal. Each
  instance runs the full `checks.sh`. No latest-LTS job. `clients_integration` and the Codacy
  upload run on the current version only, and `make clients-checks` on the development version
  only: the floor is checked in CI only (an accepted gap). **Rejected:** one job per supported
  major, deferring the matrix, a single version.
- **Raising the floor** follows the major of `dockerfiles/vite_pidgey-base/`: at the latest when
  Node.js 22 reaches end of life (30 April 2027), the floor moves to the lowest release of the
  new major that keeps every API above. A floor raise is breaking
  ([What is breaking](#what-is-breaking)).
- **Rejected:** `>=22` (22.0 to 22.11 need `--experimental-require-module`); `>=24` (drops
  Node.js 22 users while the repository runs 22).

The release jobs run on another image (Node.js 24, for npm 11), which is not the floor
([deployment/pipeline.md](deployment/pipeline.md#npm-publish-chain)).

## Checks

The Python client has its own entry point, `clients/scripts/python_checks.sh`, run by
`make clients-python-checks` (part of `make tests`) and by the CircleCI job
`clients_python_checks` on Python 3.11, 3.12 and 3.15 ([python.md](clients/python.md#checks)).

For the Node.js packages, `clients/scripts/checks.sh` is the single entry point of the checks. It takes no argument and
can be called from any working directory. It loops over the package list `nodejs cli`, in this
order because the CLI consumes the library, and for each package runs, stopping at the first
failure:

1. for `cli` only, the **committed-file lint** (the `pidgey-client` dependency must be exactly
   `file:../nodejs`) and the removal of the library copy in `clients/cli/node_modules`, so the
   CLI installs the current library source ([cli.md](clients/cli.md#the-dependency-on-the-library));
2. `yarn install --frozen-lockfile --check-files`;
3. `yarn lint`, `yarn typecheck` and `yarn coverage`;
4. for `nodejs` only, `yarn build:types`, which emits the `.d.ts` declarations into `dist/`. It
   runs before the pack check, so the pack lists them, and before the CLI's install, so the
   CLI's `file:../nodejs` copy holds `dist/` and its typecheck resolves the library's
   declarations ([nodejs.md](clients/nodejs.md#types));
5. the pack file-list check against the package's `pack-files.txt`.

Once every package has passed, it runs the **pack smoke test** (`clients/scripts/smoke_test.sh`)
once. It packs both packages, with the CLI through `pack_cli.sh`, and installs the two tarballs
together in an empty project, offline and without install scripts, then fails on:

- a packed CLI dependency range other than `^<version of clients/nodejs/package.json>`;
- a broken `exports` map: `import` of `PidgeyClient` and `PidgeyError` from `pidgey-client`;
- a failing `require(esm)` of `pidgey-client` (`require('pidgey-client').PidgeyClient`);
- a `.d.ts` failure: `clients/nodejs/specs/types/consumer.ts`, copied into the project, must
  type-check (`strict`, `nodenext`, `skipLibCheck: false`, no `@types/node`) against the installed
  `pidgey-client`, so a wrong `types` path in `exports` or a broken declaration fails with
  `Smoke test failed: consumer.ts does not type-check against the installed pidgey-client`;
- `pidgey --version` printing anything but `pidgey-cli <version> (pidgey-client <version>)`,
  or `pidgey --help` not exiting `0`.

The smoke test needs neither the network nor `pidgey-client` on the registry, because the
library tarball satisfies the CLI's dependency.

Last, it runs the **release script tests** (`clients/scripts/test/release_scripts_test.sh`)
once. They test `release_publish.sh` (in token and OIDC mode) and `trust_setup.sh` against stand-in `npm` and
`circleci` commands, so nothing is published or configured
([deployment/pipeline.md](deployment/pipeline.md#release-script-tests)). They pack both
packages with `release_pack.sh`, so the checks also fail when a package's `CHANGELOG.md` has
no `## X.Y.Z` heading for the version in its `package.json`: **a version bump adds that heading
in the same change**.

Both `make clients-checks` (which `make tests` also runs) and the CircleCI job
`clients_checks` call this same script, so a green `make tests` means a green job. The one
difference is the Node.js version: `make clients-checks` runs on the development version
only, while CI also runs the floor version ([nodejs.md](clients/nodejs.md#ci)). CI also asserts
that the working tree is unchanged after the checks, which proves no pack touched it.

## Testing approach

The Python client follows the same approach (real HTTP against a local server, 100 % coverage, a
build smoke check, integration tests against a real Pidgey) with pytest
([python.md](clients/python.md#test-approach)). The points below are the Node.js ones.

- **Real `fetch`, local server.** The unit specs exercise HTTP with real `fetch` against an
  in-process `node:http` server started per spec (`specs/support/TestServer.js` in each
  package), never a stubbed `globalThis.fetch`: only a real server proves that a redirect is
  not followed, timeouts, non-JSON bodies and the abort wiring.
- **The receiver is the spec itself.** The server records every request for the spec to assert
  on and is scripted per spec (envelope errors, delays, a reset after the request is written, a
  non-JSON or oversized body, an idle keep-alive socket). `clients_checks` runs on a single
  container with no secondary one. **Rejected:** a mock server image (WireMock, MockServer, an
  echo server) as a secondary container: it cannot easily script those transport failures,
  makes the specs slower and flakier, and adds an image to maintain.
- **Fast backoff.** The backoff is tested with a tiny `retryDelayMs` and a spy on the delay
  function, so the specs stay fast without fake timers.
- **Rules.** The test server listens on `127.0.0.1` with port `0`, and the clients under test
  target `127.0.0.1`, never `localhost`: `localhost` resolves IPv6-first, and a fixed port
  collides in parallel runs. Teardown calls `server.closeAllConnections()` before
  `server.close()`, so an idle keep-alive socket never keeps Jasmine alive.
- **Specs mirror the source tree** of each package ([nodejs.md](clients/nodejs.md#specs-layout),
  [cli.md](clients/cli.md#specs-layout)).
- **CLI subprocess spec, thin.** One CLI spec spawns the real `bin/pidgey.js`, for only what an
  in-process spec cannot prove: the real `bin` and shebang, the exit status, real pipes, signals
  and the process lifetime, including the **no-hang** case (against a keep-alive server the CLI
  exits `0` within a bounded time). Parsing, token sources, body selection, output and the
  exit-code mapping stay in the in-process specs. **Rejected:** replacing the in-process
  exit-code spec with subprocess tests; no subprocess test at all.
- **Coverage.** 100 % of lines, branches, functions and statements for both packages, with
  `c8` (`check-coverage: true`). A branch that cannot be reached takes a `c8 ignore` comment with
  a reason. Only `yarn coverage` counts (the in-process specs plus the subprocess spec, which c8
  follows through `NODE_V8_COVERAGE`); the integration specs never count. **Rejected:** 95 % for
  the CLI, a 90 % floor, merging integration coverage.
- **End-to-end in CI**, not opt-in: see [Integration](#integration).

## Integration

The unit specs run against an in-process server; the integration specs prove the clients
against a **real Pidgey**. Each Node.js package has one spec, `clients/nodejs/specs/integration/Send_spec.js`
(the library) and `clients/cli/specs/integration/Send_spec.js` (the `pidgey` CLI as a
subprocess), sharing `clients/scripts/integration_support.mjs`. Each sends a message through the
client and asserts, through Mailpit's HTTP API, that exactly one message arrived. The cases, in
both specs: a successful send; the same `Idempotency-Key` and body as a replay (`replayed: true`,
CLI exit `0`) with still one message; the same key with a different body as
`422 IDEMPOTENCY_KEY_REUSED`; a send naming the `default` integration, which succeeds, and one
naming `no-such-integration`, which is `422 UNKNOWN_INTEGRATION`; `409 NO_SMTP_CONNECTION` for a token with no SMTP connection
available (its organization has none), with `possiblySent: false`; `401 UNAUTHORIZED` for a revoked token.
`409 IDEMPOTENCY_KEY_IN_USE` is not covered: it needs a send still in flight. The clients are
built with `allowInsecureHttp` / `--allow-insecure-http` (`allow_insecure_http=True` in Python),
because the stack is plain HTTP on a non-loopback host.

The Python library has its own tests in `clients/python/tests/integration/`, against the same
stack: the cases above, the integration selector ones included, and one Django `send_mail`
through its email backend. They seed their own fixtures,
so they share neither the Node seed nor its tokens
([python.md](clients/python.md#integration-tests)).

**Stack.** A dedicated compose app service, `integration_app` (reached at `http://integration_app`,
no published host port), with its own database `pidgey_integration`, `USER_APPROVAL_REQUIRED=false`
and `SMTP_ALLOW_PRIVATE_HOSTS=true`, next to MySQL and the plain test Mailpit (`mailpit-plain`:
SMTP on `2025`, HTTP API on `9025`). For the Node.js specs,
`clients/scripts/integration_seed.mjs` creates the fixtures through the admin JSON API, with
fresh organizations per run, so reruns never collide. Each token it creates is linked to its organization's `default` integration, found through
[`GET /integrations.json`](api/endpoints/pidgey-admin/integrations.md).

**Run.** `make clients-integration` boots the stack once, runs `clients/scripts/integration.sh`
in the `clients` service (`yarn test:integration` in each Node.js package) and then, if that
passed, `clients/scripts/python_integration.sh` in the `clients_python` service (Python 3.12).
`integration_app` is stopped whatever the outcome. `make tests` runs the target too, and so does
the CircleCI job `clients_integration` (machine executor, current Node.js only, after
`clients_checks` and `clients_python_checks`), so a local run and CI do the same.

**Rejected executors:** a Docker executor with the Pidgey image as a secondary container (it
needs a Pidgey image per branch, and `build_backend` only builds at release); a primary
container carrying both PHP and Node (it needs a new CI image). Accepted trade-off: the machine
executor boots slower, and so does a local `make tests`.

**Environment handed to the Node.js specs** (by `integration.sh`):

| Variable | Value |
| --- | --- |
| `PIDGEY_INTEGRATION` | `required`, set only by `integration.sh`. |
| `PIDGEY_INTEGRATION_URL` | The Pidgey base URL, `http://integration_app`. |
| `PIDGEY_INTEGRATION_MAILPIT_URL` | The Mailpit HTTP API, `http://mailpit-plain:9025`. |
| `PIDGEY_INTEGRATION_TOKEN` | A `send` token of organization A, which has an active Mailpit connection. |
| `PIDGEY_INTEGRATION_REVOKED_TOKEN` | A revoked `send` token of organization A. |
| `PIDGEY_INTEGRATION_NO_CONNECTION_TOKEN` | A `send` token of organization B, which has no SMTP connection. |

**Skip or required** (Node.js; Python differs slightly,
[python.md](clients/python.md#integration-tests)). With `PIDGEY_INTEGRATION_URL` unset and
`PIDGEY_INTEGRATION` not `required`, every case is `pending`, so a local `yarn test:integration` without a stack passes by skipping.
With `PIDGEY_INTEGRATION=required` (CI and `make`), a missing variable fails the run, naming
the variable and never printing a token.

**One package against a running stack.** With the stack up and the six variables exported (the
seed's output), run `yarn test:integration` from `clients/nodejs/` or `clients/cli/`. The
integration specs are excluded from `yarn test` and `yarn coverage`, so they never count toward
the 100 % threshold or the Codacy upload. For the Python tests, see
[python.md](clients/python.md#integration-tests).

## Releases

The Python client is released to PyPI by the tag `pidgey-client-python-vX.Y.Z`, with TestPyPI
first ([python.md](clients/python.md#releases),
[deployment/pipeline.md](deployment/pipeline.md#pypi-publish-chain)). Its `0.1.0` is
[not on PyPI or TestPyPI](clients/python.md#first-release-010). The rest of this section is about
the npm packages.

State on 2026-11-30:

| Package | On npm |
| --- | --- |
| `pidgey-client` | `0.1.0`, published by hand, and the stub `0.0.0-stage` that npm creates for a new package name. |
| `pidgey-cli` | Not on npm. Its `0.1.0` is still to be published by hand. |

No release tag has been pushed. CI publishing is built, but its real publish path has not been
exercised, and the identifiers in `trust_setup.sh`, which sets up the trusted publishers, are
empty ([known gap](deployment/known-gaps.md#npm-publishing-from-ci-not-exercised-yet)).

**First release (#254).** `0.1.0` of both packages is a one-off manual publish from the
maintainer's machine: library first and with 2FA, the maintainer publishes the tarballs that
`release_pack.sh` produces and the dry run of `release_publish.sh` checks
([runbook](deployment/operations.md#publish-a-client-release-manually), which stays as the
emergency path for any version). The CLI's `0.1.0` is to be published from commit `75f290d`
(the merge of the release PR). The `0.1.0` tags are pushed on that commit only after the first
publish by CI, as a step of the
[first trusted publish](deployment/operations.md#first-trusted-publish) checklist; with the
version already on npm, their publish jobs end as a no-op. Why manual:

- npm removes direct publishing with a granular token in January 2027, so setting up a token
  would have served a single release;
- a trusted publisher can be configured only for an existing package, so trusted publishing
  cannot publish a first version;
- neither name existed on npm when this was decided. The `0.1.0` publish claims both names; the
  `0.0.0` placeholders once planned were never published.

Token mode (#339, see below) was added later and can publish a first version from CI. A tag runs
the scripts of its own commit, so this applies only to a tagged commit that includes #339.

Not enforced by a pipeline: the maintainer runs the checks and keeps the order, and the dry run
only warns when the CLI's library floor is missing from npm.

**CI releases.** Each package is released on its own, by its own tag (`pidgey-client-vX.Y.Z`
or `pidgey-cli-vX.Y.Z`): a CircleCI pack job, then a publish job. The pack job never holds an
npm secret. The publish job has two authentication modes, and each run uses exactly one
([deployment/pipeline.md](deployment/pipeline.md#npm-publish-chain)):

| Mode | When | How it authenticates | Log line |
| --- | --- | --- | --- |
| Token mode | `NPM_TOKEN` is set and not empty in the `pidgey-npm` CircleCI context. | With that npm granular access token ([details](deployment/pipeline.md#token-mode)). It can publish a package's first version. | `Publishing with NPM_TOKEN` |
| OIDC mode | `NPM_TOKEN` is unset or empty. | npm **trusted publishing**: the job proves its identity to npm with a CircleCI ID token, and no npm secret is stored ([details](deployment/pipeline.md#trusted-publisher)). It cannot publish a first version, since a trusted publisher needs an existing package. | `Publishing with OIDC trusted publishing` |

The maintainer switches modes by adding or removing `NPM_TOKEN` in the context; there is no
other setting, no fallback from one mode to the other, and the token value is never written to
disk or printed ([runbook](deployment/operations.md#set-up-token-publishing),
[variable](deployment/variables.md#npm-context)). In both modes, after the tag is pushed nobody
approves anything. The first release published with OIDC also follows a one-time
[checklist](deployment/operations.md#first-trusted-publish), which sets up the trusted
publishers.

- **Who can publish:** whoever can push a client release tag (today only the owner), the same
  access model as the backend deploy
  ([deployment/pipeline.md](deployment/pipeline.md#who-can-publish)). No npm token is committed
  or available to a pull request. In OIDC mode none is stored in CircleCI either; in token mode
  `NPM_TOKEN` lives only in the `pidgey-npm` context and can publish both packages until it is
  revoked or expires
  ([known gap](deployment/known-gaps.md#npm-token-mode-stores-a-long-lived-secret)).
- **Why both modes:** token mode works without a trusted publisher, so it can publish the first
  `pidgey-cli` version, which OIDC cannot. OIDC remains the long-term mode: npm removes direct
  publishing with a stored granular token in January 2027, after which token mode stops working,
  and trusted publishing needs no stored secret and no human step at release time, on the one
  CI system. Staged publishing (`npm stage publish`, then a 2FA `npm stage approve` per
  release) is a last resort only, if trusted publishing turns out not to work from CircleCI; it
  would need its own change.
- **Rejected mechanisms:** one `X.Y.Z` tag releasing every package not yet on npm (the navi
  model: a client-only release would need a backend tag, and so a backend deploy; its "skip if
  already on npm" and "wait for npm" ideas are kept); a manual `npm publish` of every release
  (no automated gate, and a tarball built on a laptop; kept as the
  [emergency path](deployment/operations.md#publish-a-client-release-manually)); GitHub Actions
  (a second CI system, which would split the release gate, the tests and the publish setup,
  though it is the only option that would give provenance today).

The logic of the jobs is in `clients/scripts/`, so the pack and a dry run of the publish also
run locally:

| Script | Role |
| --- | --- |
| `release_pack.sh` | The pack job: the tag, version and changelog gates, an install without lifecycle scripts, the pack and the file-list check. |
| `release_publish.sh` | The publish job: packs a reference from the checkout and publishes only if the pack job's tarball is byte-identical to it, in token mode with `NPM_TOKEN` or in OIDC mode with an ID token requested right before the publish ([publish script](deployment/pipeline.md#publish-script)). A real publish works only in CircleCI; its [dry-run mode](deployment/operations.md#dry-run-a-client-release-locally) needs no credential. |
| `release_lib.sh` | Shared by the two, so both read the tag, pack and check the file list in the same way. Sourced, never run. |
| `trust_setup.sh` | Not part of a job: the maintainer runs it by hand, never in CI, to set up the trusted publisher of both packages ([runbook](deployment/operations.md#run-the-trust-setup)). |
| `test/release_scripts_test.sh` | The tests of `release_publish.sh`, in both modes, and of `trust_setup.sh`, run by `checks.sh` ([Checks](#checks)). |

The pack and publish scripts pack the CLI through `pack_cli.sh`
([clients/cli.md](clients/cli.md#the-dependency-on-the-library)).

**Changelog.** Each package has a `CHANGELOG.md`: an empty `## Unreleased` heading and, below
it, the `## 0.1.0` entry of the first release. The release gate reads the `## X.Y.Z` heading of
the version being released (optionally `## X.Y.Z - YYYY-MM-DD`, without brackets around the
version). The [checks](#checks) require the heading of the current `package.json` version too.
The file does not ship in the tarball.

**Procedure and limits.** The library is released first; in CI releases, the CLI tag is pushed
only after the library is published
([operations.md](deployment/operations.md#release-a-client-package)). The packages carry
[no provenance](deployment/known-gaps.md#npm-packages-published-without-provenance).

**Rollback.** No unpublish by default: a bad release is deprecated
([runbook](deployment/operations.md#deprecate-a-client-release)) and fixed forward with a patch
release, which also moves the `latest` dist-tag. Unpublish only to remove a leaked secret,
within npm's 72-hour window, together with rotating that secret
([runbook](deployment/operations.md#unpublish-a-client-release)). No dist-tag juggling (`next`,
`beta`) and no pre-releases on `0.x`.

## Versioning

This section and [Supply chain](#supply-chain) are about the npm packages; the Python client
follows the same `0.x` rules, with its own
[breaking-change list](clients/python.md#versioning-and-breaking-changes) and no runtime
dependency.

- The first release is `0.1.0` for both packages. While on `0.x`, semver's `0.x` rules apply: a
  breaking change bumps the **minor** (`0.1.x` to `0.2.0`), anything else bumps the patch.
  Moving to `1.0.0` is a later, explicit decision.
- Package versions are independent from each other and from the backend version. The only link
  is the CLI's dependency range on the library
  ([cli.md](clients/cli.md#the-dependency-on-the-library)).
- Each package keeps a `CHANGELOG.md` ([Releases](#releases)); a version bump adds its heading
  in the same change.
- Bump with `scripts/bump-version.sh cli [X.Y.Z]` or `scripts/bump-version.sh nodejs-client
  [X.Y.Z]` rather than by hand: besides `package.json`, it updates the `VERSION` constant, the
  changelog heading and the CLI's lockfile entry for the library.
- The Python client is bumped with `scripts/bump-version.sh python-client [X.Y.Z]`, which has no
  `package.json` or CLI lockfile to update: under `clients/python/`, it changes `version` in
  `pyproject.toml`, `__version__` in `_version.py` and the `CHANGELOG.md` heading. Without a
  version, it takes the next patch of the `pyproject.toml` version.

### What is breaking

| Package | Breaking |
| --- | --- |
| Library | Removing or renaming an export, an option or a `PidgeyError` field; changing a default (`maxRetries`, `retryAmbiguous`, `timeoutMs`, `retryDelayMs`); making the retry policy retry **more** cases; changing a client-local code; narrowing or removing the loopback exemption for `http://`; dropping a Node.js major (raising the `engines` floor). |
| CLI | Removing or renaming a flag; changing an exit code or its meaning; changing what is printed on success; lowering the stdin cap; dropping a Node.js major. |

Not breaking: raising the floor of the CLI's `pidgey-client` range; a new library export (such
as `VERSION`); a new option, flag or `PidgeyError` field; a new client-local code (the docs say
codes may be added); a case that becomes **not** retried; a new opt-in (such as an environment
variable for `--allow-insecure-http`, or a `--max-body-size` flag); documentation.

### Compatibility

- The library works with **any Pidgey serving `POST /v1/messages`**. It never calls `GET /v1/openapi.json` at runtime, so servers older than that route are
  supported.
- It always sends an `Idempotency-Key` header. A Pidgey predating the header ignores it, so the
  promise above holds; only the duplicate-free retry needs a Pidgey that supports keys.
- It tolerates API growth: the success body is passed through, unknown `SMTP_*` codes follow
  their status, other unknown codes are surfaced as received
  ([nodejs.md](clients/nodejs.md#forward-compatibility)). A new request field needs a client
  release, because the request body is a whitelist.
- The [integration selector](api/endpoints/sending.md#request-selector) (`integration` in the
  library, `--integration` in the CLI) needs both a client and a server that support it (#322).
  A server without it, or an older library, drops the selector and the message goes through the
  token's lowest-id candidate, with no error. Both changelogs state the server requirement; the
  field and the flag are not breaking ([What is breaking](#what-is-breaking)), so they ship in a
  patch release.
- `/v1` itself is additive-only, enforced in backend CI
  ([api/endpoints/openapi.md](api/endpoints/openapi.md#v1-is-additive-only)); a breaking API
  change needs a `/v2` and a new major line of the clients.

## Supply chain

- **What ships.** Each package declares a `files` allowlist in `package.json`; there is no
  `.npmignore`. Specs, fixtures, the `types/` sources, coverage and lint config never enter the
  tarball; the generated `.d.ts` declarations do. devDependencies are never installed by
  consumers.
- **Pack check.** The file list of `npm pack --dry-run` is compared with a committed expected
  list per package ([nodejs.md](clients/nodejs.md#pack-check)). Comparing with the allowlist
  alone could never fail, since `npm pack` only packs what the allowlist matches; the expected
  list catches an allowlist glob that is too broad. At release, the same list is compared with
  the files of the packed tarball itself.
- **Pack smoke test** on every build, not only before a publish, so a broken tarball is found
  before the release ([Checks](#checks)).
- **No install scripts** in either package: installing them runs no code.
- **Publishing credentials.** In OIDC mode CI publishes as each package's trusted publisher
  with no stored credential, and each package's publishing access may disallow tokens
  ([deployment/operations.md](deployment/operations.md#set-up-trusted-publishing)). In token
  mode CI publishes with a granular `NPM_TOKEN` (read-write on the two packages only, bypass
  2FA, shortest practical expiry) held only in the restricted `pidgey-npm` context, and the
  publishing access must allow such a token
  ([deployment/operations.md](deployment/operations.md#set-up-token-publishing)). People need
  2FA in both modes.
- **Frozen installs.** The checks and the release pack install from the committed lockfile
  (`--frozen-lockfile`), so a release never resolves new dependency versions; the release pack
  also passes `--ignore-scripts`.
- **The publish job** runs on an image pinned by digest, installs nothing, runs no package
  lifecycle script and publishes only bytes identical to a pack of the checkout
  ([deployment/pipeline.md](deployment/pipeline.md#publish-script)).
- The approach follows darthjee/navi's `navi-hey-client` package (a `files` allowlist), adding
  the pack check and, in OIDC mode, publishing with no stored npm credential.

## Owners

| Owner | Owns |
| --- | --- |
| `nodejs` | `clients/nodejs/`. |
| `cli` | `clients/cli/`. |
| `python` | `clients/python/`, the Django backend included, and the guide `docs/guides/pidgey-python/`. |
| `infra` | `clients/scripts/` (including the pack script, the smoke test, the integration scripts, the release scripts, the trust setup and the release script tests), the `clients` compose service (with its `source/openapi` mount), the `integration_app` compose service, the `make` targets and the CI jobs. |
| `product-owner` | These docs. |

The agent `cli` is named like its folder `clients/cli/`, so the ownership rule is unambiguous;
the library folder `clients/nodejs/` names the runtime and leaves room for other runtimes under
`clients/`. A change needed in another package goes through `architect`. A behaviour change meant
for both libraries is one PR, and a `/v1` OpenAPI change regenerates the types of both in the same
PR. `security` is consulted before any dependency is added, and `email` for the Django backend's
message mapping.

## Still to come

- the manual publish of `pidgey-cli@0.1.0`, which completes the first release (#254), see
  [Releases](#releases);
- the first publish by CI: in token mode after
  [setting up the token](deployment/operations.md#set-up-token-publishing), or in OIDC mode with
  the one-time setup of the trusted publishers
  ([checklist](deployment/operations.md#first-trusted-publish));
- publishing only with OIDC before npm removes token publishing in January 2027, which closes
  the [token-mode gap](deployment/known-gaps.md#npm-token-mode-stores-a-long-lived-secret);
- the first release of the Python client, `0.1.0`
  ([python.md](clients/python.md#first-release-010)).
