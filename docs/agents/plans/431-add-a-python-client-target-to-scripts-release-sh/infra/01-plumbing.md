# Versions, summary, bump and tag plumbing

Teach the release scripts the `python-client` target everywhere a run carries it forward. Nothing
can request it yet. Always keep the order `project`, `nodejs-client`, `python-client`, `cli`.

`build_summary` gains a positional argument: it becomes
`build_summary <project> <nodejs-client> <python-client> <cli>`. Update all three callers in the
same commit.

`parse_release_head` gets a `HEAD_PYTHON_CLIENT_VERSION` global (declared and reset like the
others) and the pattern
`^(-project-($version))?(-nodejs-client-($version))?(-python-client-($version))?(-cli-($version))?$`.
The capture indexes become project 2, nodejs-client 4, python-client 6, cli 8 (cli moves from 6).

Add a `python-client)` arm to every per-target `case`. A missing arm in `release_message` or
`release_target_list` would silently reuse the previous target's version.

## Files to Change

- `scripts/release/args.sh`: declare `RELEASE_PYTHON_CLIENT="false"` and
  `PYTHON_CLIENT_VERSION=""` (needed under `set -u`).
- `scripts/release/summary.sh`: as above.
- `scripts/release.sh`: source `bump-version/python-client.sh` (with its shellcheck directive);
  pass `$PYTHON_CLIENT_VERSION` to `build_summary`; in the header comment, say "client packages"
  instead of "Node.js client packages".
- `scripts/release/branch.sh`: `default_version` calls `python_client_default_version`;
  `resolve_versions` fills `PYTHON_CLIENT_VERSION`; `bump_targets` runs
  `"$ROOT/scripts/bump-version.sh" python-client "$PYTHON_CLIENT_VERSION"`; `release_message`;
  the `build_summary` call.
- `scripts/release/pr.sh`: `release_target_list` and the `build_summary` call for the title.
- `scripts/release/tags.sh`: `target_version`, and `tag_name` printing
  `pidgey-client-python-v%s`. `wait_before_cli_tag` is unchanged.
