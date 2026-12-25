# Exercise the flow with stubs

Manual and uncommitted, in the scratch directory: a clone with a local bare `origin`, stub `gh` and `npm` on `PATH`, and short poll constants in the throwaway copy. Never run it against the real `origin`.

Cases: a first run tagging each target; a tag already on the expected commit, and on another; a declined confirmation; the npm wait timing out (exit `6`) and a re-run finishing it; a request not matching the pending PR; a superseded release; the higher-version escape; `--dry-run`. Then run `shellcheck`.

Relies on: [Testing](../../../specs/release-script.md#testing)

## Files to Change
- None committed.
