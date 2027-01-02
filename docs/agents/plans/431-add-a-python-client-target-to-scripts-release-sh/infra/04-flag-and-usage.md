# Expose the flag and usage

Accept `--python-client [X.Y.Z]` with the exact strings of the shared contracts.

## Files to Change

- `scripts/release/args.sh`:
  - `usage`: the synopsis line and the target entry;
  - `add_target`: a `--python-client` arm in both `case` statements;
  - `order_targets`: append `python-client` between `nodejs-client` and `cli`;
  - `parse_args`: add `--python-client` to the flag pattern, and to the
    `At least one of ... is required.` message.
