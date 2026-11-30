# Verify

1. `shellcheck` on the changed and new scripts, if available.
2. `make clients-checks` passes (includes the new tests).
3. In the new image, pack twice and compare, for both packages, from a clean checkout:
   `docker run --rm -v "$PWD":/repo -w /repo cimg/node:24.22.3@sha256:… bash -c 'clients/scripts/release_pack.sh pidgey-client-v<ver> /tmp/a && clients/scripts/release_publish.sh --dry-run pidgey-client-v<ver> /tmp/a/pidgey-client-<ver>.tgz'` (same for `pidgey-cli`; use the current `package.json` versions). The dry run's byte comparison must pass. Record the output in the PR.
4. Record in the PR whether `circleci run oidc get` and the empty-context OIDC behaviour could be confirmed from the CircleCI docs.

## Files to Change
- None.
