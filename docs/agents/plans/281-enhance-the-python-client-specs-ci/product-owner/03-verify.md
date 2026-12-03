# Verify

Check the edit is complete and consistent before committing:

- `grep -rn "Pending decision\*\* (#281)" docs/agents/` returns nothing.
- `grep -rn "#281" docs/agents/specs/` only shows references phrased as decided ("decided by #281"), never as pending ("left to", "stay with", "is #281's").
- The hub's pending table no longer has a #281 row, and the #282, #283 and #284 rows and markers are unchanged.
- Every new relative link resolves (`testing.md#ci` and any new sub-anchor, `development.md#makefile-targets-and-scripts`, `packaging.md#development-dependencies-and-lock`). Check the anchors against the actual headings.
- The image tags, the Poetry version and the TOML block match the issue exactly.
- `git diff --stat` touches only `docs/agents/specs/python-client.md` and `docs/agents/specs/python-client/*.md`: no code, CI, script or agent file.

## Files to Change

- None: verification only.
