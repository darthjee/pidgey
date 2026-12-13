# Release library

Create `clients/scripts/python_release_lib.sh`. It is sourced, never run, by the build script, the publish script, the tests and `python_checks.sh`. It is the Python counterpart of `release_lib.sh` and shares no code with it.

It sets `CLIENTS_DIR` and `PYTHON_DIR`, and expects the caller to define `fail()`. It provides:

- `parse_tag <tag>`: matches `^pidgey-client-python-v([0-9]+)\.([0-9]+)\.([0-9]+)$` and sets `VERSION`. It fails on anything else, PEP 440 pre-, post- and dev-releases included.
- `project_version`: prints `[project] version` (`poetry version --short`, run in `PYTHON_DIR`).
- `check_version <version>`: fails unless it equals `project_version`, naming both values.
- `check_changelog <version>`: fails if `CHANGELOG.md` is missing, or has no `^## <version>( |$)` heading (the same regex as `release_pack.sh`).
- `build_dist <out_dir>`:
  - sets `SOURCE_DATE_EPOCH` to the HEAD commit time (`git -C "$PYTHON_DIR" log -1 --format=%ct`);
  - runs `poetry build -o <out_dir>` in `PYTHON_DIR`;
  - checks that the result is exactly one `pidgey_client-<VERSION>-py3-none-any.whl` and one `pidgey_client-<VERSION>.tar.gz`.
- `wheel_members <whl>` and `sdist_members <tgz>`: list the members with `python3` (`zipfile`, `tarfile`), normalise `pidgey_client-<version>` to `pidgey_client-VERSION`, strip the sdist's top folder, and sort with `LC_ALL=C sort`.
- `check_file_lists <whl> <tgz>`: diffs both listings against `clients/python/wheel-files.txt` and `sdist-files.txt`, prints the diff, and fails on any difference.
- `check_dist_dir <dir> <version>`: fails unless the folder holds exactly the expected wheel and sdist, with no other file.

## Files to Change

- `clients/scripts/python_release_lib.sh`: new.
