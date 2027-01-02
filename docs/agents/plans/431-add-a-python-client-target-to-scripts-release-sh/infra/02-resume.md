# Resume of open and merged release PRs

Make both resume paths see the `python-client` target. The tag patterns built from `tag_name` in
`remote_has_higher_version` are anchored and require a digit right after the prefix, so
`pidgey-client-v` and `pidgey-client-python-v` tags cannot match each other; keep it so.

## Files to Change

- `scripts/release/resume.sh`: `head_matches_request` adds the `target_matches` line for
  `python-client`; `resume_open_pr` copies `HEAD_PYTHON_CLIENT_VERSION` into
  `PYTHON_CLIENT_VERSION`.
- `scripts/release/resume_merged.sh`:
  - `head_version` and `requests_higher_version` (superseding) get a `python-client` arm;
  - the loops of `find_pending_targets` and `finish_command` become
    `project nodejs-client python-client cli`;
  - `resume_merged_pr` copies `HEAD_PYTHON_CLIENT_VERSION` into `PYTHON_CLIENT_VERSION`.
