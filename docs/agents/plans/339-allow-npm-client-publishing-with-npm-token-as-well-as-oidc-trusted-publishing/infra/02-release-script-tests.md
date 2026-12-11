# Release script tests for both modes

Extend `clients/scripts/test/release_scripts_test.sh` (stub `npm` and `circleci`, nothing is
published).

- Stub `npm`: extend `config_state` (or add a field) so the recorded call shows the userconfig
  content in token mode, e.g. `userconfig=authtoken-ref` when the file holds exactly
  `//registry.npmjs.org/:_authToken=${NPM_TOKEN}`, and record whether `NPM_TOKEN` is present in
  npm's environment (`token_vars` already finds variables holding the ID token; add the same for
  the secret value).
- Replace the scenario `release_publish: NPM_TOKEN set` (which expected a failure) with
  token-mode scenarios, for the library and the CLI:
  - succeeds; logs `Publishing with NPM_TOKEN`; `circleci` is never called; `npm publish` has
    no `NPM_ID_TOKEN`, has `NPM_TOKEN`, an authtoken-ref userconfig and an empty global config;
  - the secret value is never printed and never appears in any file under the work dir (the
    npmrc holds the reference, not the value);
  - works without `circleci` on PATH (`NO_CIRCLECI_PATH`);
  - an `npm publish` failure prints the token-mode hint;
  - an already-published version is a no-op before any credential use.
- Keep `success with an empty NPM_TOKEN` and assert it runs OIDC mode (`circleci run oidc get`
  called, OIDC log line).
- OIDC scenarios: assert `NPM_TOKEN` does not reach `npm publish`, and the OIDC hint on failure.
- Keep `--dry-run, with NPM_TOKEN set`: no credential used, no `circleci` call.

## Files to Change
- `clients/scripts/test/release_scripts_test.sh` — stub recording and the scenarios above.
