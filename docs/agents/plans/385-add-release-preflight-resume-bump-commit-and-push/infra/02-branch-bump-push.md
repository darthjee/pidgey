# Branch, bump, commit and push

Relies on: [Release flow](../../../specs/release-script.md#release-flow) step 3, [CLI reference](../../../specs/release-script.md#cli-reference)

- `git checkout --detach origin/main`, then resolve omitted versions with `project_default_version`, `nodejs_client_default_version` and `cli_default_version` from `scripts/bump-version/`. Check each with `validate_semver`.
- Check out `release/<summary>`:
  - neither local nor on `origin`: create from `origin/main` with `--no-track`;
  - only on `origin`: create it tracking `origin`'s;
  - only local: check it out;
  - both: fast-forward when behind, keep when ahead, exit `1` when diverged.
- Run `scripts/bump-version.sh <version>` for the project, `scripts/bump-version.sh <target> <version>` for the clients, in `TARGETS` order.
- `git add -u`; commit only when the index differs from `HEAD`, with a message such as `Release project 1.4.0, cli 2.1.0`.
- When `git rev-list --count origin/main..HEAD` is `0`, report that there is nothing to release and exit `1` without pushing.
- With `--dry-run`, say which branch holds the commit and exit `0`. Otherwise `git push -u origin release/<summary>` (never forced).
- A failed bump, commit or push exits `1` with no recovery. The release branch stays checked out.

## Files to Change
- `scripts/release/branch.sh` — version resolution, branch, bump, commit, push.
