# Add the status script

New executable `clients/scripts/python_release_status.sh <tag>`, with `set -euo pipefail`,
`set +x +v +a`, and a header comment in the style of the other release scripts.

1. Unset `TESTPYPI_API_TOKEN`, `PYPI_API_TOKEN`, `GH_TOKEN` and `GITHUB_TOKEN` first. Source the
   lib, then `parse_tag`; a usage error or malformed tag exits `2` (the lib calls the script's
   `fail()`, so define it to exit `2`).
2. Tag: `git ls-remote origin refs/tags/<tag> 'refs/tags/<tag>^{}'`, preferring the peeled line.
3. CI, only when the tag exists:
   `curl -q -sS --max-time 30` on
   `https://api.github.com/repos/darthjee/pidgey/commits/<sha>/statuses?per_page=100`. Keep the
   newest entry of each `ci/circleci: <job>` context (the API lists newest first), parsed with
   `python3 -I`. Strip control characters from printed values.
4. Local build, only when `git rev-parse HEAD` is the tag commit and
   `git status --porcelain -- clients/python` (from the repository root) is empty. Run
   `build_dist` in a subshell, into a `mktemp -d` removed on exit, so that its `fail()` does not
   end the report; call `dist_names` in the parent. On any failure, digests are `not checked`, with
   the reason.
5. Indexes: `GET <json base>/pidgey-client/<version>/json` for both. `404` means both files
   `missing`; another status, a `curl` failure or bad JSON makes that index `unknown`. Otherwise
   print the states of the shared function.
6. On any `differs`, print `poetry --version` and the note about the CI toolchain
   (`darthjee/circleci_django:0.2.0`, Poetry 2.5.1).
7. Print the report on stdout and exit `0`, `1` or `2` as in the shared contracts.

## Files to Change
- `clients/scripts/python_release_status.sh` — new script
