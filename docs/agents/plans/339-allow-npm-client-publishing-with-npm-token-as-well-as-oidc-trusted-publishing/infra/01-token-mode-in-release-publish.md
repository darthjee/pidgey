# Token mode in release_publish.sh

Make `clients/scripts/release_publish.sh` pick its authentication mode from the environment and
remove the guard that refuses `NPM_TOKEN`.

- Remove the early `fail "NPM_TOKEN is set: remove it from the pidgey-npm context"` check.
- Decide the mode once, near the start (after argument parsing): `AUTH_MODE=token` when
  `${NPM_TOKEN:-}` is not empty, else `AUTH_MODE=oidc`. On a real publish, log
  `Publishing with NPM_TOKEN` or `Publishing with OIDC trusted publishing` (never the value).
- Dry run: unchanged. It uses no credential in either mode and does not read `NPM_TOKEN`.
- The already-published no-op and the CLI floor wait stay before any credential is used.
- Publish step:
  - **token**: do not call `fetch_id_token` (so `circleci` is not needed). Write
    `${WORK}/npmrc` with exactly one line, the literal text
    `//registry.npmjs.org/:_authToken=${NPM_TOKEN}` (use a single-quoted string so the shell
    does not expand it; derive the host from `$REGISTRY` if a helper keeps that tidy). Keep
    `${WORK}/global-npmrc` empty. Run `NPM_CONFIG_USERCONFIG=... NPM_CONFIG_GLOBALCONFIG=...
    npm publish ...` with `NPM_TOKEN` exported to that command only (it already is in the
    environment) and without `NPM_ID_TOKEN`.
  - **oidc**: as today (empty npmrc files, `fetch_id_token`, `NPM_ID_TOKEN`), but run
    `npm publish` with `env -u NPM_TOKEN` (or equivalent) so an empty `NPM_TOKEN` never reaches npm.
- Failure hint per mode:
  - token: `npm publish failed for <pkg>@<version>. If npm reported an auth error
    (E401/E403/EOTP/ENEEDAUTH), check NPM_TOKEN in the pidgey-npm context: valid, not expired,
    read-write on <pkg>, allowed to bypass 2FA, and the package's publishing access allows tokens`.
  - oidc: today's trusted-publisher hint.
- Update the header comment (steps 6–7, the "No NPM_TOKEN" paragraph, the dry-run paragraph)
  to describe both modes. Move a helper to `release_lib.sh` only if it is shared; otherwise
  keep everything in `release_publish.sh`.

## Files to Change
- `clients/scripts/release_publish.sh` — mode selection, token-mode publish, OIDC `NPM_TOKEN` scrub, per-mode hint, header comment.
- `clients/scripts/release_lib.sh` — only if a helper is extracted.
