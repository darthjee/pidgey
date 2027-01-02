# Adding a client

What a new client must add to the [release scripts](../scripts.md), so that it can be bumped and
released like the others. Why: nothing else enforces it, and no automated check verifies that
every client has both targets. The Python client was first added without either.

The rule applies from the change set that adds the client's release jobs to CircleCI. A client
without release jobs is not yet required to have the targets. The existing clients (`nodejs-client`,
`python-client` and `cli`) already have both.

## Checklist

In the same change set as its release jobs, a new client must:

- [ ] **Add its target to `scripts/bump-version.sh`** (`scripts/bump-version/<client>.sh`),
  covering every file that holds its version. That includes the entry for it in the lockfile of
  another client that depends on it, as `nodejs-client` does for `clients/cli/yarn.lock`. Places
  to change: [bump-version.md, Layout](../scripts/bump-version.md#layout).
- [ ] **Add its flag and tag to `scripts/release.sh`** (`scripts/release/*.sh`), matching the
  CircleCI tag filter. Places to change:
  [release.md, Layout](../scripts/release.md#layout).
- [ ] **Update the docs of both scripts:** [bump-version.md](../scripts/bump-version.md) and
  [release.md](../scripts/release.md).

## Points to check

- **Both entry points source the new target.** `scripts/release.sh` also sources the
  `bump-version` parts, for default versions and version validation, so wiring the new part into
  `scripts/bump-version.sh` alone is not enough.
- **The tag has its own filter.** The release tag is the one matched by the client's CircleCI tag
  filter in `.circleci/config.yml`. It matches neither the project's filter (`X.Y.Z`) nor another
  client's.
- **Dependencies between clients.** A client that depends on another client's published package
  also needs the release order (the dependency first) and a wait for that package before its own
  tag is pushed, as `cli` does for `nodejs-client`
  ([release.md](../scripts/release.md#what-a-run-does)).
