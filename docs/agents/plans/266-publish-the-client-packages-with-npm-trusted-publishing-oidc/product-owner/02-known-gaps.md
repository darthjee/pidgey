# Update the known gaps

In `docs/agents/deployment/known-gaps.md`:

- Remove "npm token publishing ends in January 2027".
- Rewrite "npm publishing not set up or exercised yet": `0.1.0` was published by hand (#254); CI publishes with trusted publishing, set up per `operations.md`; the CI publish path (OIDC exchange, trusted publisher match) is not exercised until the next release.
- "npm packages published without provenance": keep; state that trusted publishing from CircleCI does not generate provenance (npm skips it explicitly on CircleCI), and that GitHub Actions, which would, was rejected again in #266 (no second CI system). No longer point at #266 as a hoped-for fix.
- "npm publish job hardening": remove the "image referenced by a tag, not pinned by digest" and the "`NPM_TOKEN` is in the environment of every step" lines; keep the already-published no-compare line.
- "Client tags are not protected": add that the trusted publisher matches organization, project, pipeline definition and context, not the commit or branch, so this gap is unchanged.
- Fix every link to removed anchors (`#npm-token-publishing-ends-in-january-2027`) across `docs/agents/`.

## Files to Change
- `docs/agents/deployment/known-gaps.md` — as above.
- Any doc linking to a removed anchor (`grep -rn "npm-token-publishing-ends-in-january-2027" docs/agents`).
