# Build script

Create `clients/scripts/python_release_build.sh <tag> <out_dir>`, the body of #354's `python_release_build` job. It runs in order:

1. `parse_tag`, `check_version`, `check_changelog`.
2. `build_dist` into a `mktemp -d` folder.
3. `twine check --strict` on both files (`twine` from `PATH`).
4. `check_file_lists`.
5. `clients/scripts/python_smoke_test.sh` (step 04), so a release passes the same offline checks as a pull request.
6. Copies the two files into `<out_dir>`, which it creates if missing and fails on if it is not empty.

It prints one progress line per step on stderr and never prints the environment.

## Files to Change

- `clients/scripts/python_release_build.sh`: new.
