# Rewrite the npm parts of the deployment docs

**`pipeline.md`**

- npm publish chain: the `client-release` executor is `cimg/node:24.22.3` pinned by digest (npm 11.19.1, needed for trusted publishing); it is no longer the `engines` floor, which `clients_checks` keeps testing on `cimg/node:22.12.0`.
- Publish script: the steps now include the ID token fetch before `npm publish`, the empty userconfig, the `NPM_TOKEN` refusal and the auth hint; remove "`${NPM_TOKEN}`, which npm expands itself".
- Context restriction: `pidgey-npm` holds no variable; it is the context the trusted publishers match (`--context-id`), with the same project and expression restrictions. "Build jobs and context jobs": publish jobs hold no npm secret. "Who can publish": anyone who can get a job with `pidgey-npm` (a client tag push); the trusted publisher does not match the commit or branch.

**`variables.md`**

- npm context: `pidgey-npm` holds **no variable**; drop the `NPM_TOKEN` row and the token settings table; say why the context still exists (OIDC tokens and the trusted publisher's context restriction). `NPM_TOKEN` must not exist anywhere (context or project variable); the publish script refuses to run when it is set.

**`operations.md`**

- "Publish the first client release manually" → "Publish a client release manually": a general emergency path for any version when CI publishing is broken (pack, dry run, byte comparison, publish that tarball with 2FA), with the note that npm creates a `0.0.0-stage` stub for a **new** package name and that the first `npm publish` may need to be run again. Keep a short history note: `0.1.0` was published this way on 2026-11-30 (#254).
- "Set up npm publishing": replaced by the trusted publishing setup: account 2FA; publishing access "Require two-factor authentication and disallow tokens" on both packages; the `pidgey-npm` context with no variable and its restrictions; `trust_setup.sh` (fill in the IDs: where to find the organization, project, pipeline definition and context UUIDs in CircleCI), `npm trust list`; what to do when a configuration exists (revoke, rerun) or the pipeline definition ID changes.
- "Release a client package": add the one-time **first trusted publish** checklist: run `trust_setup.sh` only when the release PR is merged and green; push the tag(s) within 2 days (library first); confirm both publish jobs are green; then push the `pidgey-client-v0.1.0` / `pidgey-cli-v0.1.0` tags on `75f290d` (expected green no-op). Remove the token rotation section and the references to direct token publishing ending in January 2027.
- Troubleshooting: an auth failure of `npm publish` in CI → check `npm trust list <pkg>` against the CircleCI IDs and the context.

## Files to Change
- `docs/agents/deployment/pipeline.md` — executor, publish script, context, who can publish.
- `docs/agents/deployment/variables.md` — `pidgey-npm` holds no variable.
- `docs/agents/deployment/operations.md` — manual emergency path, trusted publishing setup, first trusted publish checklist, troubleshooting; token sections removed.
