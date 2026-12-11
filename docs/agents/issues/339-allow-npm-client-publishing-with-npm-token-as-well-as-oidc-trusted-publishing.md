# Issue: Allow npm client publishing with NPM_TOKEN as well as OIDC trusted publishing

## Description

The npm release of the client packages (`pidgey-client`, `pidgey-cli`) only supports npm
trusted publishing (OIDC from CircleCI). `clients/scripts/release_publish.sh` refuses to run
when `NPM_TOKEN` is set ("NPM_TOKEN is set: remove it from the pidgey-npm context"), and
publishes only with a CircleCI OIDC ID token, with empty user and global npmrc files so no
stored credential can be read.

OIDC is not configured yet: the four CircleCI identifiers at the top of
`clients/scripts/trust_setup.sh` (`ORG_ID`, `PROJECT_ID`, `PIPELINE_DEFINITION_ID`,
`CONTEXT_ID`) are still empty, so no trusted publisher exists on npm. Setting `NPM_TOKEN` in CI,
the usual way to publish, therefore makes the publish job fail, and there is no way to release.

The maintainer wants to choose which flow is used: a classic `NPM_TOKEN`, or OIDC trusted
publishing.

## Solution

`release_publish.sh` supports two authentication modes and picks one from the environment:

- **Token mode**: `NPM_TOKEN` is set and not empty. The script does not fetch an OIDC ID token
  and does not call `circleci`. It publishes with a user npmrc in the work directory that holds
  only `//registry.npmjs.org/:_authToken=${NPM_TOKEN}`. That is a literal environment
  reference which npm expands, so the token itself is never written to disk. The global npmrc
  stays empty.
- **OIDC mode**: `NPM_TOKEN` is unset or empty. Same as today: CircleCI ID token, empty user and
  global npmrc.

The maintainer chooses the flow by adding or removing `NPM_TOKEN` in the `pidgey-npm` context.
The script logs which mode it uses ("Publishing with NPM_TOKEN" / "Publishing with OIDC trusted
publishing"), never the token.

Every other step is unchanged in both modes: the tag gate, the reference pack, the byte
comparison, `pack-files.txt`, the "already published" no-op, the CLI floor wait,
`--ignore-scripts`, the empty run directory and the post-publish wait.

The job's auth-failure hint depends on the mode:
- **Token mode:** check that the token is valid, not expired, has publish rights on the package,
  and is allowed to bypass 2FA.
- **OIDC mode:** today's trusted-publisher hint.

## Scope

In scope:
- `release_publish.sh` (and `release_lib.sh` if helpers move there), for both packages.
- `clients/scripts/test/release_scripts_test.sh`.
- Docs: `docs/agents/deployment/pipeline.md` (Publish script, ID token, npm context),
  `operations.md` (Set up trusted publishing: steps 2–4 that forbid `NPM_TOKEN`, plus a new
  "Set up token publishing" section), `variables.md` (npm context), `known-gaps.md`.

Out of scope:
- `.circleci/config.yml`: no change. `publish_client` / `publish_cli` already attach
  `pidgey-npm`, and the pack jobs have no context.
- `trust_setup.sh` and the OIDC flow itself.
- The manual emergency path in `operations.md`, which already uses `npm login`.
- Provenance (`--provenance`), which stays off in both modes.

A side benefit: with a token, CI can publish the first `pidgey-cli` version. OIDC cannot, because
a trusted publisher needs an existing package.

## Alternatives considered

- **Explicit mode variable** (e.g. `NPM_PUBLISH_MODE=token|oidc`): rejected. It adds a second
  setting that can disagree with the first. Whether the token is present is already an explicit
  choice the maintainer makes in the context.
- **Token only, drop OIDC**: rejected. The maintainer wants to be able to choose.
- **Try OIDC, fall back to the token on failure** (or the reverse): rejected. npm reports a
  rejected OIDC exchange only as a generic auth error, and a retry after a partly failed publish
  is hard to reason about. One mode per run, no retry, as today.

## Edge cases

- `NPM_TOKEN` set but empty: OIDC mode, the same as unset.
- Token mode never exports or passes `NPM_ID_TOKEN`. OIDC mode passes no `NPM_TOKEN` to npm
  (unset it for the `npm publish` command, as a defensive measure).
- A token in a user-level or global npmrc on the executor is still ignored in both modes,
  because both npmrc files are replaced.
- `npm_config_*` environment variables: unchanged from today, in both modes.
- Dry run (`--dry-run`): unchanged. No credential is used and `NPM_TOKEN` is not read.
- Already-published version: the no-op exits before any credential is used, in both modes.
- An expired or under-scoped token, or one that needs an OTP (2FA without bypass): `npm publish`
  fails with E401/E403/EOTP and the job ends with the token-mode hint. No retry.

## Backward compatibility

- OIDC behaviour is unchanged when `NPM_TOKEN` is absent.
- The "refuse `NPM_TOKEN`" guard is removed, and the docs that say "no npm token exists" /
  "the context holds no variable" are rewritten to describe both modes.
- npm **Publishing access**: "Require two-factor authentication and disallow tokens" blocks token
  mode. The docs must say to choose it only when publishing exclusively with OIDC. For token mode,
  use "Require two-factor authentication or a granular access token with bypass 2FA enabled".

## Security considerations

- The token lives only in the `pidgey-npm` context. That context's project and tag-expression
  restrictions already limit it to client release tags, so the pack jobs, which run third-party
  code, never receive it.
- Recommended token: a granular access token with read-write access to `pidgey-client` and
  `pidgey-cli` only, "bypass 2FA" enabled, and the shortest practical expiry.
- Never echo the token. Keep the `${NPM_TOKEN}` reference in the npmrc instead of the value.
  Keep shell tracing off.
- Add a `known-gaps.md` entry: in token mode a long-lived secret can publish any version of
  either package until it is revoked or expires. OIDC mode has no such secret.

## Testing strategy

Extend `release_scripts_test.sh`, using the existing stand-in `npm` and `circleci`:
- Token mode: `circleci` is not called. The npmrc that `npm publish` receives holds the
  `${NPM_TOKEN}` reference and not the value. `NPM_ID_TOKEN` is absent. The mode is logged.
- Empty `NPM_TOKEN`: OIDC mode.
- OIDC mode: the existing cases still pass. `NPM_TOKEN` does not reach npm.
- Auth failure in each mode prints that mode's hint.
- Dry run with `NPM_TOKEN` set: no credential is used.
- Remove the test that expects a failure when `NPM_TOKEN` is set.

## Affected areas

- `clients/scripts/release_publish.sh`, `clients/scripts/release_lib.sh`
- `clients/scripts/test/release_scripts_test.sh`
- `docs/agents/deployment/pipeline.md`, `operations.md`, `variables.md`, `known-gaps.md`
