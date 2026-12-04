# Issue: Align the Node.js version wording of the pidgey-client README

## Description

Found while resolving #295 (PR #297).

When this issue was opened, the "Node.js version" section of `docs/agents/clients.md` said that both packages' READMEs say "Node.js 22.12 or later". That was no longer true for `clients/nodejs/README.md`, which #295 had changed to say Node.js `>=22.12.0`.

The area doc half of this was fixed by #298 (PR #306). `docs/agents/clients.md` now says "their READMEs state the Node.js 22.12 minimum", which is true of both READMEs whatever words they use. One inconsistency is left: the npm README is the only user-facing place that writes the minimum as `>=22.12.0`. Everywhere else it is "Node.js 22.12 or later":

- `clients/cli/README.md`
- the usage guide, `docs/guides/pidgey-nodejs/*`
- `docs/agents/deployment/operations.md`

## Problem

`clients/nodejs/README.md` says "Requires Node.js `>=22.12.0`." It is the only user-facing document that writes the minimum in npm `engines` range syntax. The CLI README and the usage guide that the npm README links to both say "Node.js 22.12 or later".

## Expected Behavior

Both client READMEs say "Requires Node.js 22.12 or later.", which matches the usage guide and stays consistent with `docs/agents/clients.md`.

## Solution

In `clients/nodejs/README.md`, change the requirement line back to the wording the rest of the user-facing docs use:

```text
Requires Node.js 22.12 or later.
```

`docs/agents/clients.md` needs no change: its neutral sentence ("their READMEs state the Node.js 22.12 minimum") stays true.

### Scope

In scope:

- The Node.js requirement line of `clients/nodejs/README.md`.

Out of scope:

- `docs/agents/clients.md`, which #298 already fixed.
- `clients/cli/README.md`, the usage guide and `operations.md`, which already use the target wording.
- The `engines` fields in `package.json` (`>=22.12.0`). They are machine-readable and stay as they are.
- The area docs `docs/agents/clients/nodejs.md` and `cli.md`. Their tables describe the `engines.node` field and are meant to quote it verbatim.

### Alternative solutions

- **Keep `>=22.12.0` in the npm README and close this issue.** Rejected. The README is the npm landing page, the semver range syntax reads less naturally than plain prose, and it would remain the one place that differs.
- **Make `clients.md` quote the exact wording again.** Rejected. Quoting the READMEs verbatim is what caused this drift in the first place, and the neutral sentence from #298 is more robust.
- **Add a check that the README wording stays consistent** (e.g. a grep in `clients/scripts/checks.sh`). Rejected as overkill for a single line of prose.

### Backward compatibility

None affected; this is a docs-only change. The README ships inside the published `pidgey-client` package, so npm shows the new wording only from the next release. No release is needed for this change alone.

### Testing strategy

No automated test. The pack file-list check is unaffected, because the file set does not change. To verify by hand, run `grep -rn "22.12" clients/*/README.md`: it should show the same "Node.js 22.12 or later" wording for both packages.

### Edge cases, performance & security

Not applicable: this is a one-line documentation change.
