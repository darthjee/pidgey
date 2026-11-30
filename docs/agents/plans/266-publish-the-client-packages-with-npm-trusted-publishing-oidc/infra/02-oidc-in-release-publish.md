# Publish with the OIDC ID token in release_publish.sh

Implement the `release_publish.sh` contract of [plan.md](../plan.md#shared-contracts):

1. After argument parsing, when not `--dry-run`: fail if `NPM_TOKEN` is set and non-empty (`${NPM_TOKEN:-}`), before any packing.
2. Remove the `NPM_TOKEN` check and the `_authToken=${NPM_TOKEN}` npmrc. Create `${WORK}/npmrc` as an empty file.
3. Add a function, e.g. `fetch_id_token`, that sets a global (non-exported) `ID_TOKEN` (no command substitution of the function itself, per the `release_lib.sh` convention): check `command -v circleci`, run `circleci run oidc get --claims '{"aud":"npm:registry.npmjs.org"}'` capturing stdout (stderr passes through), fail on non-zero exit or empty output. Keep the audience in a constant derived from `REGISTRY`'s host.
4. Call it after the floor wait, immediately before the publish. Publish with `NPM_ID_TOKEN="$ID_TOKEN" NPM_CONFIG_USERCONFIG="${WORK}/npmrc" npm publish …` inside an `if !` so a failure prints the auth hint and exits 1. Unset `ID_TOKEN` after the publish.
5. The `--dry-run` path is unchanged: no token check, no `circleci`.
6. Update the header comment: steps list (ID token fetch before step 6), "No NPM_TOKEN: publishes with a CircleCI OIDC ID token exchanged by npm (trusted publishing)", the `NPM_TOKEN`-set refusal, and the no-provenance note (npm skips provenance on CircleCI).

## Files to Change
- `clients/scripts/release_publish.sh` — OIDC ID token, empty userconfig, `NPM_TOKEN` refusal, auth hint, header comment.
