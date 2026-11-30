# Add trust_setup.sh

Create `clients/scripts/trust_setup.sh` (executable, `set -euo pipefail`, shellcheck-clean, same style as the release scripts) per the contract in [plan.md](../plan.md#shared-contracts):

- Header comment: what it does, that the maintainer runs it by hand with 2FA (one approval can skip 2FA for 5 minutes, covering both packages), only when the next release is ready (a new configuration must complete its first publish within 2 days), that it never replaces an existing configuration, and that it needs npm ≥ 11.15.0. Check `npm --version` and fail below 11.15.0.
- Constants for the IDs, empty until the maintainer fills them in; fail naming the first empty one. `--registry https://registry.npmjs.org/` on every npm call.
- For each package in order (`pidgey-client`, then `pidgey-cli`): `npm trust list <pkg> --json`; parse with `node -e` (no `jq` dependency). If one or more configurations exist, print `<pkg> already has a trusted publisher (id <id>); revoke it first: npm trust revoke --id <id> <pkg>` and remember the failure; do not create. Otherwise run `npm trust circleci <pkg> --org-id … --project-id … --pipeline-definition-id … --vcs-origin github/darthjee/pidgey --context-id … --allow-publish --yes`, then `npm trust list <pkg>`.
- Exit non-zero if any package was refused or failed. Check the exact JSON shape of `npm trust list --json` against the npm 11.19 source (`lib/commands/trust/`) when implementing.

## Files to Change
- `clients/scripts/trust_setup.sh` — new.
