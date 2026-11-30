# Issue: Publish the client packages with npm trusted publishing (OIDC)

## Description

Switch the npm publish jobs of `pidgey-client` and `pidgey-cli` from a stored npm token to npm trusted publishing (OIDC) from CircleCI, so a release is "merge the release PR, push the tag, done": no stored npm secret and no human approval at publish time.

### Context

- Follow-up of #253. Parent epic: #219.
- Owners: `infra` (CircleCI config, `clients/scripts/`), `architect` (`docs/agents/deployment/`), `security` (review).

### Timing and prerequisites

#254 made `0.1.0` a one-off **manual** publish, and the token path was never set up. No CI release can happen until this issue lands, before or after the January 2027 removal, so that deadline no longer drives this issue.

Prerequisite: both `pidgey-client` and `pidgey-cli` must exist on npm (the manual `0.1.0` publish, [operations.md](../deployment/operations.md#publish-the-first-client-release-manually)), because a trusted publisher can only be configured for an existing package. The code and docs work can start before that; configuring the trusted publishers cannot.

Order:

1. Manual `0.1.0` publish of both packages (#254 procedure).
2. Merge this issue's PR (code and docs). It publishes nothing by itself.
3. Configure the trusted publishers of both packages **only when the next real release is ready to ship**, then push its tag(s) within 2 days (library first, then CLI), because a new trusted publisher configuration must complete its first publish within 2 days.
4. The lockdown (publishing access "Require two-factor authentication and disallow tokens") is already in place from step 1. After the first green CI publish, push the `pidgey-client-v0.1.0` / `pidgey-cli-v0.1.0` tags on `75f290d` (see [Edge cases](#edge-cases)).

Steps 3 and 4 happen after this issue is closed. They are tracked only as a one-time "first trusted publish" checklist in the release procedure of `docs/agents/deployment/operations.md`, not as a separate issue.

This issue is done when its PR merges. No dedicated release is made to prove the switch; the next real release verifies it, following the steps above.

## Problem

The client publish pipeline (#253) publishes with an npm granular token, `NPM_TOKEN` in the CircleCI context `pidgey-npm`, which needs "Bypass two-factor authentication" to publish from CI.

npm's documentation announces the end of that path ([about access tokens](https://docs.npmjs.com/about-access-tokens), page last edited 2026-09-10, read 2026-11-27):

> Bypass-2FA tokens with direct-publish access are being deprecated. The ability to publish new package versions directly with a granular access token will be removed in **January 2027**.

From then on the `publish_client` / `publish_cli` jobs can no longer publish as built. Rotating the token will not help.

npm [trusted publishing](https://docs.npmjs.com/trusted-publishers) (OIDC) supports CircleCI cloud. #253 decided to keep the token and to open this follow-up for the switch.

#254 then published `0.1.0` by hand and never set the token up, so today no client release can be published from CI at all.

## Expected Behavior

- A client tag publishes with no stored npm token **and no human step**: after the tag is pushed, nobody approves anything (no 2FA prompt, no `npm stage approve`). A release is "merge the release PR, push the tag, done".
- Publishing access of both packages is "Require two-factor authentication and disallow tokens": people and tokens need 2FA or are refused, and the trusted publisher (OIDC) is the only way CI publishes.
- Staged publishing (`npm stage publish` + `npm stage approve`) needs a 2FA approval for every release, so it is **not** an acceptable outcome. It is only a last resort if trusted publishing turns out not to work from CircleCI.
- `docs/agents/deployment/` and the packaging docs describe the new mechanism, and the related known gap is removed.

## Solution

### What the npm docs say

Switch the publish jobs from `NPM_TOKEN` to npm trusted publishing.

What the npm docs say today (confirm again when working on this):

- npm CLI 11.5.1 or later and Node.js 22.14.0 or later. The `client-release` executor is `cimg/node:22.12.0` (npm 10.9.0), so it needs a newer image. The publish job packs a reference tarball and compares it byte for byte with the one from the pack job, so both jobs must keep producing identical `npm pack` output.
- The job gets the token with `circleci run oidc get --claims '{"aud": "npm:registry.npmjs.org"}'` into `NPM_ID_TOKEN`.
- A trusted publisher is configured per package (organization ID, project ID, pipeline definition ID, VCS origin, optional context IDs, allowed actions). Restrict it to the `pidgey-npm` context, so no other job satisfies it.
- A package must already exist on npm before a trusted publisher can be set up ([CircleCI guide](https://circleci.com/docs/guides/deploy/deploy-to-npm-registry/)).
- A new trusted publisher configuration must complete its first successful publish within 2 days.
- Provenance is **not** generated for CircleCI, so this does not close the provenance gap.
- No npm token was ever created (#254 published `0.1.0` by hand), so there is nothing to revoke. Publishing access of both packages is set to "Require two-factor authentication and disallow tokens" right after the manual `0.1.0` publish, not after the first CI publish: nothing depends on a token, and trusted publishing works under that setting.
- If trusted publishing is not viable, the other documented path is staged publishing (a stage-only token plus a manual 2FA approval); see [Expected](#expected): it is a last resort only.

### Alternative solutions

| Alternative | Verdict |
| --- | --- |
| **Trusted publishing (OIDC) from CircleCI** | **Chosen.** No stored secret, no human step at release time, one CI system. |
| Staged publishing (`npm stage publish` in CI, `npm stage approve` with 2FA) | Rejected as the primary path: a 2FA approval on every release. Last resort only if trusted publishing from CircleCI turns out not to work. |
| Manual publish of every release | Rejected as the primary path for the same reason. Kept as the documented emergency path ([Backward compatibility](#backward-compatibility)). |
| Keep a granular token until January 2027 | Moot: the token was never set up (#254), and the path is removed in January 2027. |
| Publish from GitHub Actions | Rejected again, as in #223 (no second CI system). It is the only option that would close the provenance gap: npm turns provenance on automatically for trusted publishing from GitHub Actions on a public repository (`lib/utils/oidc.js`). The cost is splitting the release gate, the tests and the publish setup across two CI systems. Provenance stays a known gap until npm supports it from CircleCI. |
| Install npm 11 in the jobs / pack and publish on different images | Rejected, see [Executor and npm version](#executor-and-npm-version). |

### Executor and npm version

Trusted publishing needs npm 11.5.1 or later. No Node.js 22 release bundles npm 11 (from nodejs.org/dist/index.json, checked 2026-11-30: 22.12.0 → npm 10.9.0, 22.23.5 → npm 10.9.9, 24.11.0 → npm 11.6.1, 24.22.3 → npm 11.19.1).

Decision: the `client-release` executor (shared by the pack and publish jobs) moves from `cimg/node:22.12.0` to **`cimg/node:24.22.3`, pinned by digest** (`cimg/node:24.22.3@sha256:…`, resolved when implementing).

- Pack and publish keep sharing one executor, so the publish job's reference pack stays byte-identical to the pack job's tarball, and the publish job still installs nothing.
- The executor stops being "the `engines` floor". The floor (`>=22.12.0`) stays tested by the `cimg/node:22.12.0` instance of the `clients_checks` matrix. Update the executor comment in `.circleci/config.yml` and the `client-release` description in `docs/agents/deployment/pipeline.md`.
- Pinning by digest closes the "`client-release` image is referenced by a tag, not pinned by digest" line of `known-gaps.md` (npm publish job hardening).
- Rejected: staying on Node 22 and installing npm 11 in the jobs (breaks the "publish job installs nothing" rule in the job that holds the npm context); packing on 22 and publishing on 24 (npm 10 and 11 may pack different bytes, which breaks the comparison).

### OIDC token handling

How npm 11.17 handles it (`lib/utils/oidc.js`, read 2026-11-30): inside `npm publish`, on CircleCI (`ci-info` `CIRCLE`), npm reads `NPM_ID_TOKEN` and exchanges it at `/-/npm/v1/oidc/token/exchange/package/<name>` for a short-lived token for that package only. A failed exchange **never throws**: it is logged at `verbose` level only, and the publish then fails with a generic auth error (E401/E403/ENEEDAUTH). Provenance is skipped explicitly on CircleCI. `npm view` needs no auth.

Decisions for `clients/scripts/release_publish.sh`:

- The script fetches the ID token itself, **right before `npm publish`** (after the byte comparison, the already-published check and the CLI's floor wait): `circleci run oidc get --claims '{"aud":"npm:registry.npmjs.org"}'`. The token is passed only in the environment of that one command (`NPM_ID_TOKEN="$id_token" npm publish …`): never exported, never printed, and still no shell tracing. The floor wait therefore cannot outlast the token. `.circleci/config.yml` stays a plain call of the script.
- The `_authToken=${NPM_TOKEN}` npmrc and the `NPM_TOKEN` check are removed. `NPM_CONFIG_USERCONFIG` points at an empty file in the work directory, so the OIDC exchange is the only credential npm can use.
- Fail clearly: a clear failure when `circleci` is missing or `circleci run oidc get` fails or returns nothing. When `npm publish` fails, the script adds a hint naming what to check (the trusted publisher of the package: organization, project, pipeline definition, `pidgey-npm` context). No automatic retry and no `--loglevel verbose` by default; debugging is a manual rerun.
- `--dry-run` is unchanged: no token, no `circleci` needed.
- This removes the "`NPM_TOKEN` is in the environment of every step of the publish job" line of `known-gaps.md` (npm publish job hardening): the job holds no npm secret at all.

### Trusted publisher configuration

From `npm help trust` (npm 11.17, read 2026-11-30): `npm trust circleci [package] --org-id <uuid> --project-id <uuid> --pipeline-definition-id <uuid> --vcs-origin <provider/owner/repo> [--context-id <uuid>...] [--allow-publish] [--allow-stage-publish]` is the command-line equivalent of the npm website form. It needs npm 11.15.0 or later, account-level 2FA, and an existing package. The registry allows **one configuration per package**: replacing one means `npm trust list`, `npm trust revoke --id <id>`, then creating it again. One 2FA approval can skip 2FA for the next 5 minutes, which covers both packages.

Decisions:

- A committed script, `clients/scripts/trust_setup.sh`, runs `npm trust circleci` for `pidgey-client` and `pidgey-cli`, then `npm trust list` for each. The IDs are committed in the script: they are identifiers, not secrets. It is run by hand by the maintainer (2FA), at step 3 of [Timing and prerequisites](#timing-and-prerequisites), only when the next real release is ready.
- The same configuration for both packages:
  - `--org-id`, `--project-id`, `--pipeline-definition-id`: from the CircleCI project settings;
  - `--vcs-origin github/darthjee/pidgey`;
  - `--context-id` of `pidgey-npm` only, so no job without that context can publish;
  - `--allow-publish` only; **not** `--allow-stage-publish` (staged publishing is not an acceptable outcome).
- The `pidgey-npm` context stays, with `NPM_TOKEN` deleted from it. It no longer holds a secret: it is the publish gate the trusted publisher matches, and its existing project restriction and tag expression restriction ([pipeline.md](../deployment/pipeline.md#context-restriction)) stay. To confirm when implementing: CircleCI issues OIDC tokens only to jobs that use at least one context, and an empty context still works for that.
- `docs/agents/deployment/operations.md` replaces the token setup of "Set up npm publishing" with: run `trust_setup.sh`, check `npm trust list`, push the release tag(s) within 2 days, then the lockdown. `variables.md` drops `NPM_TOKEN` from the `pidgey-npm` context.

### Edge cases

- **`0.0.0-stage` stub.** On the first publish of a new name, npm created a stub version `0.0.0-stage` ("Temporary package placeholder for staged publishing", `"stub": true`) and the first `npm publish` of `0.1.0` did not go through; a second run published it. The stubs are deprecated by hand as a #254 follow-up (`npm deprecate <pkg>@0.0.0-stage "..."`); the docs mention that npm creates this stub for a new package name.
- **2-day window expired, or the configuration changed.** `trust_setup.sh` refuses to touch a package that already has a trusted publisher: it fails for that package and prints the `npm trust revoke --id <id> <pkg>` command to run by hand. Nothing is silently replaced.
- **CircleCI pipeline definition ID changes** (project re-added, GitHub integration migrated). The OIDC claims stop matching, and the publish fails with the auth hint. `operations.md` says: update the ID in `trust_setup.sh`, revoke the old configuration, run the script again.
- **Rerun of a publish job after a successful publish.** The already-published check runs before the ID token is fetched, so the rerun is a no-op success that needs no OIDC.
- **Publish succeeded but the wait for npm timed out.** Unchanged: the job fails, and a rerun is the no-op above.
- **`pidgey-client-v0.1.0` / `pidgey-cli-v0.1.0` tags.** They are pushed on `75f290d` after this issue lands. The tag runs that commit's (old, token-path) configuration, which ends at "already on npm: nothing to publish" before the `NPM_TOKEN` check: a green no-op, provided the `pidgey-npm` context exists.
- **A tag on an old commit for an unpublished version** runs the token-path configuration and fails at "`NPM_TOKEN` is not set". Nothing is published; no handling needed.
- **Tag on a commit outside `main`.** The trusted publisher matches organization, project, pipeline definition and context, not the commit or branch, so this stays the known gap "Client tags are not protected". Out of scope.
- **Both tags pushed at once.** Unchanged known gap ("Releasing both clients at once"). Out of scope.

### Backward compatibility

- **Package consumers:** unaffected. Same content, same `engines` (`>=22.12.0`); only the npm that packs changes (10 → 11), within one image for both jobs.
- **`release_publish.sh`:** same usage (`[--dry-run] <tag> <tarball>`) and same `--dry-run`. A real publish needs `circleci` and an OIDC-capable job instead of `NPM_TOKEN`. If `NPM_TOKEN` is present in the environment of a real publish, the script **fails at the start**: "NPM_TOKEN is set: remove it from the pidgey-npm context". A leftover secret never sits in the publish job unnoticed. `--dry-run` does not check it.
- **`release_pack.sh`, `make` targets, `clients_checks`:** unchanged; the matrix keeps testing the floor on `cimg/node:22.12.0`.
- **`.circleci/config.yml` workflows:** same jobs, contexts and serial group; only the `client-release` image changes.
- **Old tagged commits:** see [Edge cases](#edge-cases).
- **Manual publishing docs:** "Publish the first client release manually" in `operations.md` becomes a general **"Publish a client release manually"** emergency path (any version), for when CI publishing is broken. It keeps the pack, dry run and byte comparison steps and mentions the `0.0.0-stage` stub npm creates for a new name. The `0.1.0`-specific parts become a short history note (published by hand on 2026-11-30).

### Performance and security

Performance: negligible, one `circleci run oidc get` call before the publish.

Security, which is what the `security` review checks:

1. **Trust boundary: from a secret to an identity.** Before, whoever could read `NPM_TOKEN` could publish, from anywhere, until it expired. Now only a job whose OIDC claims match (organization, project, pipeline definition, `pidgey-npm` context) can publish, during that job. "Who can publish" becomes "who can get a job running with `pidgey-npm`": its project restriction, tag expression restriction and SSH-rerun exclusion ([pipeline.md](../deployment/pipeline.md#context-restriction)) must stay as they are.
2. **The `--context-id` restriction is mandatory.** The pack job runs third-party code (`yarn install`, `tsc`), has no context and must never get one. Without the context restriction, any job of the project (a pack job, a PR build) could get a matching token. Both trusted publishers list `pidgey-npm` and nothing else.
3. **ID token exposure.** Fetched in the publish step only, after all checks; held in a local variable and passed only to `npm publish`; never echoed, exported or written to disk; no shell tracing. npm exchanges it for a short-lived token for one package, kept in memory. The default `CIRCLE_OIDC_TOKEN` of context jobs has another audience (the organization ID), so npm cannot exchange it and does not read it.
4. **No long-lived npm secret anywhere.** No token exists, `pidgey-npm` holds no variable, the script fails if `NPM_TOKEN` is set, and publishing access disallows tokens. A leaked CircleCI variable can no longer publish.
5. **Publish job supply chain.** Image pinned by digest, nothing installed, `--ignore-scripts` kept, npm run from an empty directory with an empty userconfig, the byte comparison unchanged.
6. **`trust_setup.sh`** runs only on the maintainer's machine, with 2FA, never in CI. The committed UUIDs are identifiers that grant nothing on their own.
7. **Still open (known gaps, out of scope):** client tags not protected (the trusted publisher does not match the commit or branch), no provenance, the already-published no-op.

### Testing strategy

Today no test of the release scripts is committed: #253 verified `release_publish.sh` by hand (a stand-in `npm`, `--dry-run`), and `clients_checks` does not cover `clients/scripts/release_*.sh`.

Decision: **committed shell tests, run in CI.** A new test script (for example `clients/scripts/test/release_scripts_test.sh`) puts stub `npm` and `circleci` executables first on `PATH`. They record their arguments and environment and answer as each scenario needs. `clients/scripts/checks.sh` runs it, so `clients_checks` (and `make clients-checks`) cover it. The tests also cover the existing paths of #253 from now on.

Scenarios:

| Script | Scenario | Expected |
| --- | --- | --- |
| `release_publish.sh` | real publish, all checks pass | `circleci run oidc get --claims '{"aud":"npm:registry.npmjs.org"}'` runs **after** the byte comparison, the already-published check and (CLI) the floor wait; `npm publish` gets `NPM_ID_TOKEN` and an empty userconfig; no other `npm` call sees the token |
| | `NPM_TOKEN` set (real publish) | fails at the start, before packing |
| | `circleci` missing, exits non-zero, or prints nothing | clear failure; `npm publish` never runs |
| | `npm publish` fails | the trusted-publisher hint is printed |
| | version already on npm | no-op success; `circleci` never runs |
| | `--dry-run` | `circleci` never runs; `NPM_TOKEN` not checked |
| | every scenario | the stub token string never appears in stdout or stderr |
| | tarball differs from the checkout | fails, nothing published (existing behaviour) |
| `trust_setup.sh` | no configuration exists | `npm trust circleci <pkg>` with exactly the expected flags (`--vcs-origin`, the three IDs, `--context-id` of `pidgey-npm`, `--allow-publish` and **not** `--allow-stage-publish`), then `npm trust list <pkg>`, for both packages |
| | a configuration exists | refuses for that package, prints the `npm trust revoke --id <id> <pkg>` command, creates nothing |

Executor: packing each package twice in `cimg/node:24.22.3@sha256:…` (local `docker run`) gives byte-identical tarballs, recorded in the PR; the `clients_checks` floor instance (`cimg/node:22.12.0`) stays green, with the new tests passing on both Node versions.

The real CI path (OIDC exchange, trusted publisher match) is first exercised at the next real release, following the "first trusted publish" checklist of `operations.md`.

### Scope

In scope (the PR):

- `.circleci/config.yml`: the `client-release` executor and its comment ([Executor and npm version](#executor-and-npm-version)).
- `clients/scripts/release_publish.sh` ([OIDC token handling](#oidc-token-handling), [Backward compatibility](#backward-compatibility)) and its tests.
- `clients/scripts/trust_setup.sh`, new ([Trusted publisher configuration](#trusted-publisher-configuration)), and its tests.
- The committed release-script tests and their call from `clients/scripts/checks.sh` ([Testing strategy](#testing-strategy)).
- `docs/agents/deployment/pipeline.md`, `operations.md` (npm setup rewritten, the "first trusted publish" checklist, the emergency manual path, the release procedure), `variables.md` (`pidgey-npm` holds no variable), and the packaging docs.
- `docs/agents/deployment/known-gaps.md`:
  - remove "npm token publishing ends in January 2027";
  - remove the "`client-release` image is referenced by a tag, not pinned by digest" and "`NPM_TOKEN` is in the environment of every step of the publish job" lines of "npm publish job hardening" (the other line stays);
  - rewrite "npm publishing not set up or exercised yet" to: the CI publish path is set up but not exercised until the next release;
  - keep "npm packages published without provenance", no longer pointing at #266 as a hoped-for fix.

Out of scope (known gaps that stay as they are): provenance, client tags not protected, releasing both clients at once, type declarations not verified at publish, the already-published no-op not comparing content, the `pidgey-deploy` context restriction.

Manual, not part of the PR: publishing `pidgey-cli@0.1.0`, deprecating the `0.0.0-stage` stubs, setting publishing access, deleting `NPM_TOKEN` from `pidgey-npm` if it was ever added, running `trust_setup.sh` and pushing the next release, pushing the `v0.1.0` tags.

## Benefits

- CI publishing works again, and keeps working after npm removes token publishing in January 2027.
- No long-lived npm secret exists anywhere; a leaked CircleCI variable can no longer publish.
- A release needs no human step after the tag is pushed.
- The publish job's image is pinned by digest, and the release scripts get committed tests in CI.
