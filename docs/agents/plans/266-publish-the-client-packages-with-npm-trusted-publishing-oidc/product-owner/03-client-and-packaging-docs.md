# Update the client and packaging docs

- `docs/agents/clients.md` — Releases: replace "nothing is published yet" with the real state (`0.1.0` published by hand, CI publishing with trusted publishing from the next release); the publish job holds no npm secret; add `trust_setup.sh` and `test/release_scripts_test.sh` to the `clients/scripts/` row and the scripts table; checks: `checks.sh` also runs the release script tests.
- `docs/agents/specs/node-client/packaging.md` — the token sections ("Superseded by #266", the `pidgey-npm` holding `NPM_TOKEN`, rotation) become the as-decided trusted publishing design: executor, OIDC, trusted publisher, no human step, staged publishing as last resort, GitHub Actions rejected again; "no release tag is pushed until #266 lands" becomes the `v0.1.0` tag step of the first trusted publish checklist.
- `docs/agents/specs/node-client.md` and `docs/agents/specs.md` — the summary line: `0.1.0` is published, CI publishing uses trusted publishing (#266).

## Files to Change
- `docs/agents/clients.md`
- `docs/agents/specs/node-client/packaging.md`
- `docs/agents/specs/node-client.md`
- `docs/agents/specs.md`
