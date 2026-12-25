# Wire the entrypoint and verify

Relies on: [Testing](../../../specs/release-script.md#testing)

- The script checks out other commits while running: source every file (including `bump-version/lib.sh`, `project.sh`, `nodejs-client.sh`, `cli.sh`) before the first checkout, and wrap the body in `main`, called as `main "$@"; exit` on one line.
- Order: `parse_args`, preflight, resume detection, branch and bump, push. After a push, say the remaining steps are not implemented and exit `1`.
- Update the header comment of `scripts/release.sh`, which says nothing is implemented.
- Run `shellcheck`.
- Verify with `--dry-run` only, in a throwaway clone from GitHub with the changes committed there, so no branch is left in the shared repository and nothing is pushed: dirty tree (exit `1`, nothing changed), clean first run (one commit), second run (no second commit).

## Files to Change
- `scripts/release.sh` — source the new files and run the steps.
