# Share the served-files comparison

Move the `COMPARE_SERVED` Python code from `python_release_publish.sh` into
`python_release_lib.sh`, as a function that only reports. It takes the index's JSON answer and,
optionally, a reference folder, and uses `WHEEL_NAME` and `SDIST_NAME`. It prints one
`<state><TAB><name>` line per file: first the served files in the served order (`matches`,
`differs`, `unexpected`, or `not checked` without a reference folder), then `missing` for each
expected file not served. It fails when the answer is not the expected JSON.

Served names come from the network: print them with `repr()` for `unexpected`, so they cannot
forge a line or send terminal escapes.

`read_served` in the publish script then builds `MISSING` from the `missing` lines and fails on the
first `unexpected` or `differs` line with today's messages and exit behaviour.

## Files to Change
- `clients/scripts/python_release_lib.sh` — add the comparison function
- `clients/scripts/python_release_publish.sh` — use it; behaviour and messages unchanged
