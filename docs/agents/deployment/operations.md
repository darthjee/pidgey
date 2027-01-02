# Operations

Runbooks for releasing Pidgey, for the manual tasks the deploy does not automate, for
publishing the Node.js client packages to npm (from
[Set up token publishing](#set-up-token-publishing) on) and for publishing the Python client to
PyPI (from [Set up PyPI publishing](#set-up-pypi-publishing) on).

Placeholders: `<live>` is the live folder (`$SSH_REMOTE_DIR`), `<domain>` is Pidgey's domain.
Commands on the host run over SSH as the host user (see [variables.md](variables.md)).

## Release

`scripts/release.sh` releases the project (and, with other flags, the
[npm client packages](#release-a-client-package) and the
[Python client](#release-the-python-client)) in one run: version bump, release PR, merge, wait
for CI in `main`, tag and GitHub release. Run it from a clone of the repository, on a maintainer's machine or
anywhere with the same credentials; it needs no AI session. When it cannot be used,
[release by hand](#release-by-hand). Both paths end with [the same
verification](#verify-the-release).

### Run the release script

```bash
scripts/release.sh [--project [X.Y.Z]] [--cli [X.Y.Z]] [--nodejs-client [X.Y.Z]] [--python-client [X.Y.Z]] [--yes] [--dry-run]
```

| Flag | Releases or does | Version when omitted |
| --- | --- | --- |
| `--project [X.Y.Z]` | The project. | README's "Next Release". |
| `--nodejs-client [X.Y.Z]` | The `pidgey-client` npm package. | Its next patch. |
| `--python-client [X.Y.Z]` | The `pidgey-client` PyPI package. | Its next patch. |
| `--cli [X.Y.Z]` | The `pidgey-cli` npm package. | Its next patch. |
| `--yes` | Skips every confirmation (see below). | |
| `--dry-run` | Stops after the local commit: no push, PR, merge, tag or GitHub release. | |
| `--help` | Prints the usage and exits `0`, whatever else is given. | |

- Running it with no argument also prints the usage and exits `0`; it never defaults to a
  project release.
- Targets can be combined, and then share one branch and PR. They are always processed in the
  order `project`, `nodejs-client`, `python-client`, `cli`.
- Omitted versions are read from `origin/main`, or from the branch name of a
  [resumed](#resume-a-release) release.
- **`--yes` also skips the confirmations of the tags**, which deploy to production
  (`--project`) or publish a package to npm or PyPI (the client flags). Without it, only `y` or `yes`
  confirms, once before the merge and once before each tag.
- `--yes` with `--dry-run` is accepted and changes nothing.

It needs:

- `git` with push access to `origin`, and `gh` installed and authenticated;
- `npm`, when both clients are released together;
- a clean working tree. Untracked files count as dirty.

`--dry-run` runs the preflight, the resume detection, the bump, the branch creation and the
commit, so the result can be inspected. It still fetches `origin` and queries GitHub. When there
is a release to resume, it reports it and exits `0` without doing anything else.

The script **changes the checkout**: preparing a release, it detaches at `origin/main` and then
checks out the release branch, and it does not return to the previous one. A run can therefore
end on the release branch (also after `--dry-run`) or detached at `origin/main`.

Argument errors exit `2`:

| Condition | Message |
| --- | --- |
| Unknown argument | `Unknown flag: <flag>. See --help.` |
| Target flag given twice | `<flag> given more than once. See --help.` |
| Version not in `X.Y.Z` form | `Invalid version for <flag>: <value>` |
| Arguments given, but no target flag | `At least one of --project, --cli, --nodejs-client, --python-client is required. See --help.` |

A run that is not a [resume](#resume-a-release) also refuses, with exit `1`, a `python-client`
version (given or defaulted) whose tag is already on `origin`, also with `--dry-run` and when other
targets are combined with it:

```
The tag pidgey-client-python-vX.Y.Z is already on origin: nothing was pushed. Choose a higher --python-client version, or rerun the CircleCI workflow of the tag if its publish failed.
```

No branch is created and the checkout is left detached at `origin/main`. If the publish of that tag
failed, [rerun its workflow](#rerun-a-failed-pypi-publish) instead of releasing again.

### What a run does

1. **Preflight:** checks the clean tree and the required commands, then runs
   `git fetch --prune origin`.
2. **Resume detection:** looks for a [release to resume](#resume-a-release).
3. **Branch and bump:** creates `release/<summary>` from `origin/main`, for example
   `release/project-1.4.0` or `release/project-1.4.0-cli-2.1.0`, runs
   `scripts/bump-version.sh` once per target, commits the changes and pushes the branch. A
   branch of that name that already exists (left by `--dry-run` or by a failed PR creation) is
   reused without rebasing: it is fast-forwarded to `origin`'s copy when behind, and the bumps
   run again. The run stops when the branch diverged from its `origin` copy, or has no commit
   ahead of `origin/main` (nothing to release).
4. **PR:** opens `Release <summary>` into `main`, listing each target and version.
5. **Wait for the PR:** polls it every 30 seconds, for up to 30 minutes. `main` has **no branch
   protection**, so a PR can look mergeable before CI starts; the script itself requires a
   successful CircleCI `main` check, every other check and commit status finished and passed
   (`SUCCESS`, `NEUTRAL` or `SKIPPED`), a `mergeable` PR and a `mergeStateStatus` of `CLEAN` or
   `UNSTABLE`. **Checks whose name starts with `Codacy` are ignored**, both waiting and failing.
6. **Merge:** asks for confirmation, then squash merges with `--match-head-commit` set to the
   head that was seen green, so a later push is never merged unchecked. The release branch is
   not deleted. A PR that someone else merged during the wait is taken as merged.
7. **Wait for `main`:** waits, for up to 30 minutes, for the same checks to be green on the
   PR's merge commit.
8. **Tag:** tags that merge commit once per target and pushes the tags one at a time:

   | Target | Tag |
   | --- | --- |
   | `project` | `X.Y.Z` |
   | `nodejs-client` | `pidgey-client-vX.Y.Z` |
   | `python-client` | `pidgey-client-python-vX.Y.Z` |
   | `cli` | `pidgey-cli-vX.Y.Z` |

   The tags are lightweight and unsigned. Before the first push, every tag of the run is checked:
   one that exists, on `origin` or locally, on another commit stops the run with nothing pushed.
   A tag already on `origin` at the merge commit is skipped, and a local one at that commit is
   just pushed.

   Once a tag is on `origin`, also one that was already there, the script creates its GitHub
   release, titled with the tag and with GitHub's generated notes
   (`gh release create <tag> --verify-tag --generate-notes --title <tag>`). A release that
   already exists is left as it is. Creating a release asks for no confirmation of its own.

The run ends by listing the tags. It does not follow the deploy or publish pipelines: watch them
in CircleCI and [verify the release](#verify-the-release).

### Resume a release

After fixing what stopped a run, run the script again. It resumes instead of starting over. Only
a PR from this repository into `main`, with a `release/<summary>` head and `X.Y.Z` versions, is
resumed: **PRs from forks are never considered**, since the repository is public.

A PR matches the request when both name the same targets and every version given equals the
PR's (an omitted version matches any).

- **Merged release PR lacking a tag or a GitHub release** (checked first): the run goes to the
  wait for `main`, tags the PR's merge commit where needed and creates the missing releases.
  For each target only the merged PR with its highest version counts (the last merged one, on
  equal versions), and it is pending when `origin` has no higher version tag of that target and
  either lacks that version's tag or GitHub lacks its release. So an abandoned or older version
  is never tagged or released after a newer one. The request must name every target of the
  branch, even a complete one; a superseded target is neither tagged nor released.
  - When pending PRs exist and none matches, or more than one does, the run stops and lists
    each one with what it lacks and the command that finishes it. This also holds when only a
    release is missing, for example after one was deleted.
  - To give up a merge commit that will never be green, request an explicit **higher** version
    for every pending target of its PR. That PR is then ignored and a new release starts.
  - A release query that fails for another reason than "release not found" stops the run.
- **Open release PR:** when it matches, the run continues from the wait for the PR, without
  bumping or pushing again. Otherwise it stops and names the PR. More than one open release PR
  also stops the run: close all but one.

### Failures and exit codes

The script prints the reason (and the PR URL, when it has one) and exits without attempting a
recovery.

| Exit code | Cause |
| --- | --- |
| `1` | Dirty working tree, missing command, failed `git` or `gh` step, failed bump, diverged branch, nothing to release, PR in the way (see [Resume a release](#resume-a-release)), declined or unreadable confirmation, tag on another commit, failed tag push, or failed GitHub release query or creation. |
| `2` | [Argument error](#run-the-release-script). |
| `3` | A check failed on the PR, or on the merge commit in `main`. The failing names are printed. |
| `4` | The PR has merge conflicts: the release branch needs rebasing. |
| `5` | The PR cannot be merged (for example `BLOCKED`, `BEHIND` or `DRAFT`), was closed unmerged, or the merge was refused; or waiting for the PR, its merge commit or `main` timed out. |
| `6` | A combined client release timed out waiting for the library on npm (see [Release a client package](#release-a-client-package)). |

A failed query of the PR or of the checks is retried until the timeout and is never read as
green.

### Release by hand

1. **Release PR:** on a branch, run `scripts/bump-version.sh [X.Y.Z]` (README's versions and the
   `version` of `frontend/package.json`), commit, open a PR into `main` and merge it once CI is
   green.
2. Make sure the commit to release is on `main` and its CI is green.
3. Tag it with a bare semver tag (`X.Y.Z`, no `v` prefix) and push the tag:

   ```bash
   git tag X.Y.Z <commit>
   git push origin X.Y.Z
   ```

4. Create its GitHub release:

   ```bash
   gh release create X.Y.Z --verify-tag --generate-notes --title X.Y.Z
   ```

### Verify the release

1. Watch the `main` workflow for the tag in CircleCI: the check jobs, then `build_backend`,
   `build_frontend`, `upload_backend`, `upload_frontend` and `release` (see
   [pipeline.md](pipeline.md#deploy-chain)).
2. Check the deployment:
   - `https://<domain>/health.json` returns `200`;
   - unknown paths return `404`:
     `curl -s -o /dev/null -w '%{http_code}' https://<domain>/does-not-exist.json` prints `404`;
   - `https://<domain>/` loads;
   - an unknown extensionless path redirects into the UI:
     `curl -sI https://<domain>/does-not-exist` shows `302` and
     `Location: /#/does-not-exist`;
   - the UI assets are compressed:
     `curl -sI -H 'Accept-Encoding: gzip' https://<domain>/assets/<bundle>.js` (a bundle name
     taken from the built `index.html`) shows `Content-Encoding: gzip`. If it does not, record
     it in [known-gaps.md](known-gaps.md);
   - the HSTS header is sent: `curl -sI https://<domain>/health.json` and
     `curl -sI https://<domain>/` both show `Strict-Transport-Security: max-age=86400`;
   - the migrations are applied: `cd <live> && $PHP_BIN bin/migrate --status` lists no
     pending migration;
   - `bin/`, `vendor/` and `config/` are not web-reachable (for example
     `https://<domain>/config/.env` and `https://<domain>/vendor/autoload.php` do not return
     their content).

There is no automated test of the deploy workflow itself: it only runs against the real host.
Besides this check, it is covered by the `darthjee/scripts` test suite (the script's
behaviour) and by the pre-swap guards (`SSH_KNOWN_HOSTS` set, `bin/check-config`,
`bin/migrate`, and the `release` check that staging exists).

> Folded from spec `docs/agents/specs/release-script.md` by #381.

## Rerun a failed workflow

Use **Rerun from failed** in CircleCI. It keeps `CIRCLE_WORKFLOW_WORKSPACE_ID`, so the rerun
refills the same staging folder instead of starting a new one. Every step is safe to repeat:
`upload` (rsync), `link` (`ln -sfn`), `bin/check-config` and `bin/migrate` (already applied
migrations are skipped).

Going back to older code works only because every migration keeps working with the previous
release's code (expand first, contract in a later release; see
[architecture/database.md](../architecture/database.md#compatibility-with-the-previous-release)).
Rerunning an older workflow, or tagging an older commit, runs that commit's `bin/migrate`, which
stops before the swap when the database has an applied migration the commit has no file for
([validation](../architecture/database.md#validation)). To go back past a migration, release a
new tag that restores the older code and keeps every migration file.

**One limit: the contract migrations (`0028`–`0030`, #323).** They drop
`smtp_connections.organization_id` and `active_organization_id`, so only the code of the release
with integration management and the request selector (#320 to #322), or later, works on that
schema. Older code, release 0.6.0 included, uses the dropped column and fails. There is no down
migration and no repair: fix forward.

## Failure before the swap

When `upload_*`, `bin/check-config` or `bin/migrate` fails, the `release` action never runs
and the live release is untouched. Read the job output (`bin/check-config` names each failed
check, never a value), fix the cause and push a new tag. Fix a shared `.env` problem on the
host, then rerun the workflow instead.

A failed migration stops at the first failing file; each file is atomic. Fix it with a **new**
migration in a new tag, never by editing an applied one. The exception is a failure caused by
the data, such as the one below: repair the rows and rerun the workflow.

Migrations run before the swap, so a failure after them (or between them and the swap) leaves
the old release running on the new schema. That is safe because every migration keeps working
with the previous release's code (expand first, contract in a later release; see
[architecture/database.md](../architecture/database.md#compatibility-with-the-previous-release)).

### A connection without an integration blocks `0028`

`0028_make_smtp_connections_integration_id_not_null.sql` fails with `Invalid use of NULL value`
when an SMTP connection still has no integration (`0025` and `0026` give every such row the
organization's `default` one, so only a row written while the migrations ran can be left). The
files before it stay applied, and rerunning the workflow does not run them again.

1. Find the rows:

   ```sql
   SELECT id, organization_id, name, active FROM smtp_connections WHERE integration_id IS NULL;
   ```

2. Delete each row, or assign it to an integration **of the same `organization_id`**: another
   organization would receive the connection, and its stored password could not be decrypted
   there. Assign it as inactive (an integration accepts one active connection) and activate it
   in the admin UI afterwards if wanted:

   ```sql
   SELECT id, slug FROM integrations WHERE organization_id = <organization_id>;
   UPDATE smtp_connections SET active = FALSE, integration_id = <integration_id>
   WHERE id = <connection_id>;
   ```

   If the organization has no integration, create one in the admin UI first.
3. [Rerun the workflow](#rerun-a-failed-workflow).

## Failure in `Cleanup`

When the `Cleanup` step fails, the swap already happened: the new release is live and the
workflow is marked failed only so the leftover folders get noticed. Do not rerun the workflow
from failed, since that reruns the whole `release` job and staging no longer exists. Read the
job output, fix the cause, and remove the stale folders by hand (see
[Removing stale staging folders](#removing-stale-staging-folders)).

## Broken swap

`release` runs, in one SSH command:

1. check that staging exists;
2. remove any leftover `<live>_old_<ts>`, then move `<live>` to `<live>_old_<ts>`;
3. move staging to `<live>`;
4. remove `<live>_old_<ts>`.

If the chain breaks between steps 2 and 3, `<live>` does not exist and the site is down. Look
at the folders on the host:

| State | Meaning | Action |
| --- | --- | --- |
| `<live>` exists, no `<live>_old_*` | The swap completed (or never started). | None. |
| `<live>` missing, `<live>_old_<ts>` and staging exist | Live was moved aside, staging was not moved in. | Restore: `mv <live>_old_<ts> <live>`. |
| `<live>` exists, `<live>_old_<ts>` exists | The swap completed but the old folder was not removed. | Remove `<live>_old_<ts>` by hand. |

After restoring, fix the cause and push a new tag (or rerun the workflow).

Even a successful swap leaves a window of a few milliseconds where `<live>` does not exist and
requests fail. This is accepted.

## Removing stale staging folders

The `Cleanup` step of the `release` job removes staging folders older than one day after each
successful swap (see [pipeline.md](pipeline.md#deploy-script)). Use this runbook as a fallback:
when the `Cleanup` step failed, or to remove a folder younger than one day that is known to be
dead (for example, left by a failed workflow you will not rerun).

1. List them: `ls -d "$SSH_REMOTE_TEMP_DIR"-*` (with the variable's value).
2. Check in CircleCI that no deploy workflow is running. Never remove a folder that belongs
   to a running workflow, and keep the folder of a workflow you still plan to rerun from
   failed.
3. Remove the rest with `rm -rf`.

## Switch to separate DB users

One-time, manual step done by the owner, after the release that adds `DB_MIGRATE_USER` /
`DB_MIGRATE_PASSWORD` (#109) is live. The grants of each user are in
[server.md](server.md#database-users).

Edit the shared `.env` on the host (`$REMOTE_HOME/$SHARED_DIR/.env`), in this order:

1. Add `DB_MIGRATE_USER` / `DB_MIGRATE_PASSWORD` with the **current** `DB_USER` /
   `DB_PASSWORD` values (the user with DDL rights). Check the file:
   `cd <live> && $PHP_BIN bin/check-config`, then `$PHP_BIN bin/migrate --status`.
2. Switch `DB_USER` / `DB_PASSWORD` to the data-only app user. Check the file again with
   `bin/check-config`, then check that `https://<domain>/health.json` returns `200` and
   `https://<domain>/` loads.
3. On the next deploy, check that the `release` job's `bin/migrate` succeeds and that
   `cd <live> && $PHP_BIN bin/migrate --status` lists no pending migration.

The order matters: if `DB_USER` is switched before `DB_MIGRATE_*` exists, `bin/migrate` falls
back to the data-only user and the next deploy's migrations fail.

To roll back, set `DB_USER` / `DB_PASSWORD` back to the migration user's values; no deploy is
needed, since `public/index.php` loads `config/.env` on every request.

## Rotate the deploy key

1. Generate a new ed25519 key: `ssh-keygen -t ed25519 -N '' -f <new key>`.
2. Add the public half to the host user's `~/.ssh/authorized_keys` with `restrict`:
   `restrict ssh-ed25519 AAAA... <comment>`.
3. Update `SSH_PRIVATE_KEY` in the `pidgey-deploy` context with the new private key, in the
   one-line format (see [variables.md](variables.md#ssh_private_key-format)).
4. Deploy (push a new tag or rerun the last release) to confirm the new key works.
5. Remove the old key's line from `authorized_keys`.

## Rotate the host key

If the host's SSH key changes, the context jobs fail on host key verification. Re-run
`ssh-keyscan -t ed25519`, check the fingerprint against the host's own and update
`SSH_KNOWN_HOSTS` (see [variables.md](variables.md#ssh_known_hosts-format)).

## Rotate `SECRET_KEY`

1. Generate a new key: `openssl rand -hex 32` (at least 32 bytes, no `,`).
2. Edit the shared `.env` on the host (`$REMOTE_HOME/$SHARED_DIR/.env`):
   - **routine rotation:** move the current `SECRET_KEY` into `PREVIOUS_SECRET_KEYS`, then set
     the new `SECRET_KEY`; remove the old one from `PREVIOUS_SECRET_KEYS` after at least
     `ACCESS_TOKEN_TTL`;
   - **leaked key:** set the new `SECRET_KEY` and drop the leaked key at once, without moving
     it to `PREVIOUS_SECRET_KEYS`.
3. Check the file: `cd <live> && $PHP_BIN bin/check-config`.

No deploy is needed: `public/index.php` loads `config/.env` on every request, so the change
takes effect on the next request.

What it invalidates (see
[api/authentication/access-token.md](../api/authentication/access-token.md#key-rotation)
and [architecture/configuration.md](../architecture/configuration.md#secret-keys)): only
access tokens signed with a key that is no longer `SECRET_KEY` or in `PREVIOUS_SECRET_KEYS`.
Clients get a `401` and refresh; refresh tokens are not signed with the key, so nobody is
logged out unless their refresh token has also expired. Today no endpoint reads `SECRET_KEY`
yet, so a rotation has no visible effect until authentication ships.

## Rotate `SMTP_ENCRYPTION_KEY`

Stored SMTP passwords are encrypted with `SMTP_ENCRYPTION_KEY`; keys in
`PREVIOUS_SMTP_ENCRYPTION_KEYS` are used only to decrypt (see
[email/password-encryption.md](../email/password-encryption.md)).

1. Generate a new key: `openssl rand -hex 32` (at least 32 bytes, no `,`, different from
   `SECRET_KEY`).
2. Edit the shared `.env` on the host (`$REMOTE_HOME/$SHARED_DIR/.env`): move the current
   `SMTP_ENCRYPTION_KEY` into `PREVIOUS_SMTP_ENCRYPTION_KEYS`, then set the new
   `SMTP_ENCRYPTION_KEY`.
3. Check the file: `cd <live> && $PHP_BIN bin/check-config`.
4. Re-encrypt: `$PHP_BIN bin/reencrypt-smtp-passwords`, then run
   `$PHP_BIN bin/reencrypt-smtp-passwords --check` until it reports no row under an old key and
   no unreadable row.
5. Remove the old key from `PREVIOUS_SMTP_ENCRYPTION_KEYS`.

- **Leaked key:** same steps, but remove the leaked key right after step 4 instead of keeping
  it around.
- No deploy is needed: `public/index.php` loads `config/.env` on every request. The deploy
  never runs `bin/reencrypt-smtp-passwords` itself.
- Removing an old key before step 4 has finished leaves its rows unreadable: the test email
  (and later sends) answer `409 SMTP_PASSWORD_UNREADABLE` until the key is restored as a
  previous key or the password is set again. Back up every key separately from the database
  (see [server.md](server.md#shared-env)).

## Add `SMTP_ENCRYPTION_KEY` before the first release that validates it

`bin/check-config` refuses a missing `SMTP_ENCRYPTION_KEY` once the encryption ships, and the
release pipeline runs it before the swap. Add the key to the shared `.env` (step 1 and 2 of
the rotation above, with no previous key) **before** deploying that release, otherwise the
release stops before going live. No SMTP rows exist in production yet, so nothing needs
migrating.

## Set up token publishing

CI publishes the client packages in one of two modes (see
[pipeline.md](pipeline.md#npm-publish-chain)): with `NPM_TOKEN` when the `pidgey-npm` context
holds it, otherwise with trusted publishing (OIDC, see
[Set up trusted publishing](#set-up-trusted-publishing)). Token mode needs no trusted publisher,
so it can also publish the first version of a package, such as the first `pidgey-cli`.

1. Enable 2FA on the npm account.
2. Create a **granular access token** on npm: read-write on `pidgey-client` and `pidgey-cli`
   only, **bypass 2FA** enabled, and the shortest practical expiry. A token that needs a
   one-time password cannot publish from CI.
3. In each package's **Settings** → **Publishing access**, select **Require two-factor
   authentication or a granular access token with bypass 2FA enabled**. "Require two-factor
   authentication and disallow tokens" blocks token mode.
4. Create the CircleCI context `pidgey-npm` with the project restriction and the expression
   restriction in [pipeline.md](pipeline.md#context-restriction), if it does not exist, and add
   the variable `NPM_TOKEN` with the token. Never store it as a project variable. After saving,
   check that **both** restrictions are listed on the context page.
5. Check that "Pass secrets to builds from forked pull requests" is off.

The publish job logs `Publishing with NPM_TOKEN`. Renew the token before it expires: replace the
value in the context, then revoke the old token on npm.

**Switching modes.** The presence of `NPM_TOKEN` is the only switch. To move to OIDC, complete
[Set up trusted publishing](#set-up-trusted-publishing), delete `NPM_TOKEN` from the context, and
revoke the token on npm. To move back to token mode, follow the steps above, including step 3.

## Set up trusted publishing

In OIDC mode CI publishes the client packages with npm trusted publishing (see
[pipeline.md](pipeline.md#trusted-publisher)): no npm secret is stored, and no one approves a
publish. The setup is done by hand and only part of it is in the repository.

Needed first: both packages on npm, since a trusted publisher can only be configured for an
existing package. `pidgey-client` is; `pidgey-cli` was not on 2026-11-30, so its `0.1.0` has to
be [published by hand](#publish-a-client-release-manually).

1. Enable 2FA on the npm account.
2. Only when publishing exclusively with OIDC: in each package's **Settings** → **Publishing
   access**, select **Require two-factor authentication and disallow tokens** and save, right
   after the package's first publish. People and tokens then need 2FA or are refused; trusted
   publishers keep working
   ([trusted publishers](https://docs.npmjs.com/trusted-publishers), read 2026-11-30). This
   setting blocks [token mode](#set-up-token-publishing); while token mode may still be used,
   keep "Require two-factor authentication or a granular access token with bypass 2FA enabled".
3. Create the CircleCI context `pidgey-npm`, if it does not exist, with the project restriction
   and the expression restriction in [pipeline.md](pipeline.md#context-restriction). To use
   OIDC, remove `NPM_TOKEN` from the context (and revoke that token on npm): while it is set, the
   publish uses token mode. After saving, check that **both** restrictions are listed on the
   context page: without them any job of the project could publish. To prove it, a job on a
   throwaway branch that attaches the context must be refused as unauthorized.
4. Check that no `NPM_TOKEN` project variable exists and that "Pass secrets to builds from
   forked pull requests" is off.
5. Fill in the four identifiers at the top of `clients/scripts/trust_setup.sh`, which are empty
   until then, and commit them. They are identifiers, not secrets.

   | Constant | Where to find it in CircleCI |
   | --- | --- |
   | `ORG_ID` | Organization settings: the organization ID. |
   | `PROJECT_ID` | Project settings → Overview: the project ID. |
   | `PIPELINE_DEFINITION_ID` | Project settings → Project Setup: the pipeline definition ID. |
   | `CONTEXT_ID` | Organization settings → Contexts → `pidgey-npm`: the context ID. |

6. Do **not** run the script yet. A new trusted publisher must complete its first publish
   within 2 days, so it is run only when a release is ready to ship (see
   [First trusted publish](#first-trusted-publish)).

### Run the trust setup

From the maintainer's machine, never from CI. It needs npm 11.15.0 or later, an npm login on an
account with 2FA and an interactive terminal:

```bash
clients/scripts/trust_setup.sh
```

For `pidgey-client`, then `pidgey-cli`, the script:

1. reads the package's trusted publishers. When npm asks for 2FA, it runs `npm trust list` in
   the terminal: approve it and choose to skip 2FA for the next 5 minutes, so that one approval
   covers both packages;
2. refuses a package that already has a publisher, printing the `npm trust revoke` command to
   run by hand. It never replaces a configuration;
3. otherwise runs `npm trust circleci` with the settings in
   [pipeline.md](pipeline.md#trusted-publisher), then `npm trust list`.

A refused or failed package does not stop the other; the script then ends with an error naming
it. npm does not check a configuration when it is saved, so compare what `npm trust list <pkg>`
prints with the identifiers in CircleCI for both packages.

### Replace a trusted publisher

Needed when the 2-day window expired, when a setting changed, or when CircleCI's pipeline
definition ID changed (the project was added again, or the GitHub integration migrated):

1. If an identifier changed, update it in `trust_setup.sh`.
2. For each package to replace, take its ID from `npm trust list <pkg>` and revoke it:
   `npm trust revoke --id <id> <pkg>`.
3. [Run the trust setup](#run-the-trust-setup) again. It sets up the packages with no
   publisher and refuses the others, which then makes it end with an error.
4. Push the release tag within 2 days.

## Release a client package

CI publishes a release. After the tag is pushed there is nothing to approve. The first release
published this way also follows [First trusted publish](#first-trusted-publish).

[`scripts/release.sh`](#run-the-release-script) is the primary path, with `--nodejs-client`,
`--cli` or both, alone or together with `--project`:

```bash
scripts/release.sh --nodejs-client --cli
```

Usage, confirmations, resuming and exit codes are the ones of [Release](#release). It bumps the
packages, merges the release PR, pushes `pidgey-client-vX.Y.Z` and `pidgey-cli-vX.Y.Z` on the
merge commit and creates their GitHub releases. When both are released it keeps the required order:

1. it pushes the library tag;
2. it waits for the library on the public npm registry, running
   `npm view pidgey-client@X.Y.Z version` every 30 seconds for up to 30 minutes;
3. only then it asks to confirm, and pushes, the CLI tag.

The `project` tag, when also released, is pushed before both, so the wait never delays the
deploy. If the wait times out (exit `6`), the CLI tag is not pushed: fix the library publish
(see [Rerun a failed publish](#rerun-a-failed-publish)) and run the script again. The wait is on
the release's library version even when a newer release superseded its library tag; if that
version never reached npm, give up the release with a
[higher version](#resume-a-release).

After the run, check `publish_client` / `publish_cli` in CircleCI and `npm view`, as in steps 3
to 6 below.

### Release a client package by hand

1. **Release PR:** bump `version` in the package's `package.json` (`clients/nodejs/` or
   `clients/cli/`) and add its `CHANGELOG.md` entry, a `## X.Y.Z` heading (optionally
   `## X.Y.Z - YYYY-MM-DD`). A release of both packages bumps both in the same PR.
   `scripts/bump-version.sh nodejs-client [X.Y.Z]` and `scripts/bump-version.sh cli [X.Y.Z]` do
   all of it: the `package.json` version, the `VERSION` constant (`lib/version.js`,
   `cli/version.js`), the `CHANGELOG.md` heading and, for the library, the `pidgey-client`
   entry of `clients/cli/yarn.lock`. Without a version they bump the patch.
2. After the merge, check that CI is green on `main`, then tag the merge commit and push the
   tag. When releasing both, push **only the library tag** first:

   ```bash
   git tag pidgey-client-vX.Y.Z <commit>
   git push origin pidgey-client-vX.Y.Z
   ```

3. Watch the `main` workflow for the tag: the check jobs, `pack_client`, then
   `publish_client` (see [pipeline.md](pipeline.md#npm-publish-chain)).
4. `npm view pidgey-client@X.Y.Z version` prints the version.
5. **Only after `publish_client` succeeded**, tag and push the CLI, if it is released too:

   ```bash
   git tag pidgey-cli-vX.Y.Z <commit>
   git push origin pidgey-cli-vX.Y.Z
   ```

   Pushing both tags at once can skip the library publish (see
   [known-gaps.md](known-gaps.md#releasing-both-clients-at-once)).
6. Check `pack_cli`, `publish_cli` and `npm view pidgey-cli@X.Y.Z version`.

A CLI-only release needs only its own tag: the library version it depends on is already on
npm.

Then create the GitHub release of each pushed tag, as in step 4 of
[Release by hand](#release-by-hand), with the client tag as tag and title.

### First trusted publish

A one-time checklist, for the first release published by CI. Do it only when that release is
ready to ship.

- [ ] `pidgey-client` and `pidgey-cli` exist on npm, and steps 1 to 5 of
      [Set up trusted publishing](#set-up-trusted-publishing) are done.
- [ ] Both restrictions are listed on the `pidgey-npm` context page.
- [ ] The release PR is merged and CI is green on `main`.
- [ ] [Run the trust setup](#run-the-trust-setup) and check `npm trust list` for both packages.
- [ ] Within 2 days, push the release tag(s) as in
      [Release a client package](#release-a-client-package): the library first, then the CLI
      once `publish_client` succeeded.
- [ ] The publish jobs are green and `npm view` prints the new versions.
- [ ] Check which CircleCI integration the project uses (GitHub App or OAuth) and what a
      manually triggered pipeline lets one choose, then update
      [client tags are not protected](known-gaps.md#client-tags-are-not-protected).
- [ ] A package that was **not** released within those 2 days has an expired publisher:
      [replace it](#replace-a-trusted-publisher) before its first release.
- [ ] Push the `pidgey-client-v0.1.0` and `pidgey-cli-v0.1.0` tags on `75f290d`, one at a time,
      waiting for each workflow to end. Each tag runs the configuration of that commit, which
      still expects a token; with the version already on npm, its publish job ends as a no-op
      (`already on npm: nothing to publish`) before it looks for the token. It needs the
      `pidgey-npm` context to exist, since that configuration attaches it, and the version to be
      on npm: for a version that is not, the job fails with `NPM_TOKEN is not set` and publishes
      nothing. (That message comes from the configuration of `75f290d`, not from today's
      script.)
- [ ] Remove
      [npm publishing from CI not exercised yet](known-gaps.md#npm-publishing-from-ci-not-exercised-yet)
      from the known gaps, recording anything that had to change.

If trusted publishing turns out not to work from CircleCI, publish
[by hand](#publish-a-client-release-manually) meanwhile. Staged publishing (`npm stage publish`
in CI, then `npm stage approve` with 2FA for every release) is only a last resort and needs its
own change.

> Folded from spec `docs/agents/specs/release-script.md` by #381.

## Dry-run a client release locally

Runs the gates, the pack, the byte comparison and `npm publish --dry-run`. Nothing is
published, and neither a credential nor `circleci` is needed. Use Node.js 22.12 or later, with
Yarn and npm, from the repository root. The tag does not need to exist in git, but its version
must equal the one in `package.json`, and `CHANGELOG.md` must have that entry; to try it before
the release PR, add the heading locally and do not commit it.

```bash
out="$(mktemp -d)"
clients/scripts/release_pack.sh pidgey-client-vX.Y.Z "$out"
clients/scripts/release_publish.sh --dry-run pidgey-client-vX.Y.Z "$out/pidgey-client-X.Y.Z.tgz"
```

For the CLI, use `pidgey-cli-vX.Y.Z` and `pidgey-cli-X.Y.Z.tgz`. `--dry-run` must be the
first argument. When the version is already on npm, the publish script ends as a no-op; when
the library floor of the CLI is not on npm, it only warns.

## Rerun a failed publish

Use **Rerun from failed** in CircleCI, not an SSH rerun, which neither gets the context nor is
accepted by npm. A publish is safe to repeat: when npm already serves the version, the job
succeeds without publishing and without an ID token.

| Failure | Action |
| --- | --- |
| A gate of the pack job (tag, version, `CHANGELOG.md`, file list) | Fix it in a new commit on `main`. If the version was never published, delete the tag and push it on the new commit, or release the next patch version. |
| The publish job reports that the tarball differs from the checkout | Nothing was published. Rerun the **whole** workflow, so the tarball is packed again. If it differs again, treat the pack job as suspect (a dependency changing files) and investigate before retrying. |
| The CLI gave up waiting for the library floor | Publish the library first, then rerun the CLI workflow. |
| A publish job shows as skipped | The npm serial group was busy with a newer pipeline. Rerun the workflow once no publish job is running or waiting. |
| `circleci is not on PATH`, `circleci run oidc get failed` or `printed nothing` (OIDC mode) | Nothing was published. Check that the job runs on the `client-release` executor with the `pidgey-npm` context, and CircleCI's message above the failure. |
| `npm publish failed`, with `E401`, `E403`, `EOTP` or `ENEEDAUTH`, after `Publishing with NPM_TOKEN` | Token mode. Check that `NPM_TOKEN` in the `pidgey-npm` context is valid and not expired, is read-write on the package, has "bypass 2FA" enabled, and that the package's publishing access allows tokens (see [Set up token publishing](#set-up-token-publishing)). Replace the token if needed, then rerun. |
| `npm publish failed`, with `E401`, `E403` or `ENEEDAUTH`, after `Publishing with OIDC trusted publishing` | See [Troubleshoot an npm authentication failure](#troubleshoot-an-npm-authentication-failure). |
| npm did not serve the new version within 5 minutes | Rerun: the job succeeds once npm answers. |

## Troubleshoot an npm authentication failure

For OIDC mode. npm reports a rejected OIDC exchange only as a generic authentication error; the reason is
logged at `verbose` level, which the release script does not enable. Check, in order:

1. `npm trust list <pkg>` shows a publisher. If there is none, or it was not used within 2 days
   of its creation, [replace it](#replace-a-trusted-publisher).
2. Its organization ID, project ID, pipeline definition ID and context ID equal the ones in
   CircleCI, and its VCS origin is `github.com/darthjee/pidgey`.
3. The job used the `pidgey-npm` context and was not an SSH rerun.

Fix the cause, then rerun the job.

## Publish a client release manually

The **emergency path**, for any version, when CI publishing is broken: the release scripts still
pack the tarballs and run the release gate, and only the publish command is run by hand.

Needed: a clean checkout of the release commit on `main`, with its CI green; Node.js 22.12 or
later, with Yarn and npm; an npm login (`npm whoami`) on the account that owns the packages,
with 2FA. The release scripts always use the public registry, but the `npm` commands run by hand
follow the local npm configuration: if `npm config get registry` does not print
`https://registry.npmjs.org/`, add `--registry https://registry.npmjs.org/` to each of them,
the login included. Run everything on the host (not in a container), from the repository root,
in one shell session (the steps share `$out` and `$version`), the library first. For a release
of one package only, do only its steps.

1. Pack the library. This checks the tag/version match and the `CHANGELOG.md` entry, installs
   from the frozen lockfile, packs and checks the file list. The tag does not need to exist in
   git:

   ```bash
   out="$(mktemp -d)"
   version=X.Y.Z
   clients/scripts/release_pack.sh "pidgey-client-v$version" "$out"
   ```

2. Dry-run the publish, which adds the byte comparison with a second pack of the checkout:

   ```bash
   clients/scripts/release_publish.sh --dry-run "pidgey-client-v$version" "$out/pidgey-client-$version.tgz"
   ```

3. Publish **that tarball**, never a fresh pack, and confirm with 2FA:

   ```bash
   npm publish "$out/pidgey-client-$version.tgz" --access public
   ```

4. Check that `npm view "pidgey-client@$version" version` prints the version; do not go on
   until it does.
5. Repeat steps 1 and 2 for the CLI (set `version` to the CLI's version):

   ```bash
   clients/scripts/release_pack.sh "pidgey-cli-v$version" "$out"
   clients/scripts/release_publish.sh --dry-run "pidgey-cli-v$version" "$out/pidgey-cli-$version.tgz"
   ```

   Before publishing, check the `pidgey-client` range the pack printed for the packed CLI, and
   that the dry run found that library version on npm. A missing library is only a warning
   there, and a hand-run publish does not wait for it. Then publish that tarball:

   ```bash
   npm publish "$out/pidgey-cli-$version.tgz" --access public
   ```

6. Check the result:

   ```bash
   npm view "pidgey-cli@$version" version
   npm view "pidgey-cli@$version" dependencies
   npm view pidgey-client dist-tags
   npm view pidgey-cli dist-tags
   npm install -g pidgey-cli
   pidgey --version
   ```

7. Check that each published package has the publishing access of
   [step 2 of the setup](#set-up-trusted-publishing).
8. The version's tag may be pushed afterwards, on the published commit: its publish job ends as
   a no-op. Such a no-op does not count as the first publish of a new trusted publisher.

When a check fails before a publish, nothing was published for that package: fix it on `main`
and start again from the new commit. A published version number cannot be published again.

**A new package name.** On the first publish of a name, npm creates a stub version
`0.0.0-stage` ("Temporary package placeholder for staged publishing"), and the first
`npm publish` may not go through; run it again. Deprecate the stub afterwards:
`npm deprecate <package>@0.0.0-stage "<reason>"`.

**History.** `pidgey-client@0.1.0` was published this way on 2026-11-30 (#254), with the stub
behaviour above; no tag was pushed for it. `pidgey-cli` was not on npm on that date: publish its
`0.1.0` from `75f290d`, so that the tag pushed there later matches it.

## Deprecate a client release

A bad release is deprecated and fixed forward, not unpublished. From the maintainer's machine
with 2FA, never from CI:

```bash
npm deprecate <package>@<version> "<reason>; use <fixed version>"
```

Then [release](#release-a-client-package) a patch version, which also moves the `latest`
dist-tag. A fixed library patch reaches every CLI install without a CLI release.

## Unpublish a client release

Only to remove a leaked secret, within npm's 72-hour window, from the maintainer's machine:
`npm unpublish <package>@<version>`. **Rotate the leaked secret too**; unpublishing does not
undo copies already downloaded. Then release a new version: npm does not accept a version
number twice.

## Set up PyPI publishing

CI publishes the Python client with one project-scoped API token per index (see
[pipeline.md](pipeline.md#pypi-publish-chain)). This is done once, by the maintainer only, with
the first release (#355). The name reservation that creates the project is done.

1. Enable 2FA on the PyPI and TestPyPI accounts.
2. On TestPyPI and on PyPI, create an API token whose **scope is the project `pidgey-client`**.
   Delete any account-wide token, including the one used to publish the `0.0.0` placeholder.
3. Create the CircleCI contexts `pidgey-testpypi` and `pidgey-pypi`, each with the project
   restriction and the expression restriction in
   [pipeline.md](pipeline.md#context-restriction).
4. Add `TESTPYPI_API_TOKEN` to `pidgey-testpypi` and `PYPI_API_TOKEN` to `pidgey-pypi`, one
   variable each. Never store either as a project variable.
5. After saving, check that **both** restrictions are listed on each context page, and that
   "Pass secrets to builds from forked pull requests" is off.

## Release the Python client

CI publishes a release. After the tag is pushed there is nothing to approve. The first one also
follows [First PyPI publish](#first-pypi-publish).

[`scripts/release.sh`](#run-the-release-script) is the primary path, with `--python-client`,
alone or together with other targets:

```bash
scripts/release.sh --python-client
```

Usage, confirmations, resuming and exit codes are the ones of [Release](#release). It bumps the
package, merges the release PR, pushes `pidgey-client-python-vX.Y.Z` on the merge commit and
creates its GitHub release. The tag does not wait for any other package: in a combined run it is
pushed before the npm wait that precedes the CLI tag. The script does not follow the publish
pipeline: continue with steps 3 and 4 below.

A version equal to the one in `origin/main` and not tagged yet changes nothing in the bump: alone,
the run stops with nothing to release, so tag it by hand; combined with a target that does produce
a change, it is tagged on the merge commit.

When the script cannot be used, steps 1 and 2 are the manual fallback:

1. **Release PR:** on a branch, run `scripts/bump-version.sh python-client [X.Y.Z]` (without a
   version, the next patch). It sets the version in `clients/python/pyproject.toml` and in
   `clients/python/src/pidgey_client/_version.py`, and adds the `## X.Y.Z` heading to
   `clients/python/CHANGELOG.md` (the date, `## X.Y.Z - YYYY-MM-DD`, is optional and added by
   hand).
2. After the merge, check that CI is green on `main`, then tag the merge commit and push the tag:

   ```bash
   git tag pidgey-client-python-vX.Y.Z <commit>
   git push origin pidgey-client-python-vX.Y.Z
   ```

3. Watch the `main` workflow for the tag: the check jobs, `python_release_build`,
   `python_publish_testpypi`, then `python_publish_pypi` (see
   [pipeline.md](pipeline.md#pypi-publish-chain)). To see where the attempt stands (tag, jobs and
   the files on both indexes), run this from `clients/python/` on the checked-out tag. It only
   reads and needs no token:

   ```bash
   poetry run ../scripts/python_release_status.sh pidgey-client-python-vX.Y.Z
   ```

4. Check that `pip install pidgey-client==X.Y.Z`, in a clean virtualenv, installs it from PyPI.

The tag is independent of the npm tags: a `pidgey-client-vX.Y.Z` tag releases only the Node.js
library.

### First PyPI publish

A one-time checklist, for `0.1.0` (#355).

- [ ] #363 (the Django backend's shared client cache) and #352 (integration tests) are done.
- [ ] [Set up PyPI publishing](#set-up-pypi-publishing) is done, with both restrictions listed on
      both contexts.
- [ ] The release PR is merged and CI is green on `main`.
- [ ] [Dry-run the release](#dry-run-a-python-client-release-locally) passes for both indexes.
- [ ] Push `pidgey-client-python-v0.1.0` on the merge commit.
- [ ] All three jobs are green.
- [ ] `pip install pidgey-client==0.1.0` works, and `0.0.0` stays yanked.
- [ ] Remove
      [PyPI publishing from CI not exercised yet](known-gaps.md#pypi-publishing-from-ci-not-exercised-yet)
      from the known gaps, recording anything that had to change.

## Dry-run a Python client release locally

Runs the gates, the build, the byte check and the comparison with what the index serves. Nothing
is published and no token is needed. It needs a git checkout, Poetry 2.5.1 (the release
executor's), Python 3.11 or later, `curl` and network access to the index; neither
`TESTPYPI_API_TOKEN` nor `PYPI_API_TOKEN` may be set. The tag does not need to exist in git, but
its version must equal the one in `pyproject.toml`, and `CHANGELOG.md` must have that entry.

```bash
cd clients/python
poetry sync --with release
out="$(mktemp -d)"
tag=pidgey-client-python-vX.Y.Z
poetry run ../scripts/python_release_build.sh "$tag" "$out"
poetry run ../scripts/python_release_publish.sh --dry-run --index testpypi "$tag" "$out"
poetry run ../scripts/python_release_publish.sh --dry-run --index pypi "$tag" "$out"
```

For a version the index already serves, it succeeds only when the served files are byte-identical
to the local build; otherwise it fails, as the real publish would. So `0.0.0`, the placeholder,
fails.

## Rerun a failed PyPI publish

Use **Rerun from failed** in CircleCI, not an SSH rerun, which does not get the context. A publish
is safe to repeat: the job uploads only the files the index does not serve yet, and uploads
nothing when it serves them all (on TestPyPI it still runs the install check).

Before acting, `clients/scripts/python_release_status.sh <tag>`, run on the checked-out tag, shows
where the attempt stands (see [Release the Python client](#release-the-python-client), step 3).

| Failure | Action |
| --- | --- |
| A gate of the build job (tag, version, `CHANGELOG.md`, `twine check`, file lists, smoke check) | Nothing was published. Fix it in a new commit on `main`, then delete the tag and push it on that commit. |
| The dist folder differs from the one built from the checkout | Nothing was published. Rerun the **whole** workflow, so the files are built again. If it differs again, treat the build job as suspect and investigate. |
| `TESTPYPI_API_TOKEN` or `PYPI_API_TOKEN` is unset, or the other index's one is set | Each context must hold only its own variable. Fix it and rerun from failed. |
| `twine upload` fails with `403` | Check the token in that index's context: valid and scoped to `pidgey-client`. Replace it if needed (see [Rotate or revoke a PyPI token](#rotate-or-revoke-a-pypi-token)), then rerun from failed. |
| Only one of the two files was uploaded | Rerun from failed: the missing one is uploaded. |
| The index does not serve the files after 300 s, or the TestPyPI install fails | Rerun from failed. If `import pidgey_client` fails, the release is broken: fix it and release the next patch version. |
| The index serves a file with another digest, or a file that was not built | Something else published that version, or the bytes changed. Check who uploaded it before touching anything. If the maintainer did, delete nothing and release the next patch version. If nobody should have, treat the token as leaked (see [Rotate or revoke a PyPI token](#rotate-or-revoke-a-pypi-token)). |

A version that reached TestPyPI cannot be rebuilt with other content, since the index refuses a
filename twice: release the next patch version instead.

## Publish a Python client release manually

The **emergency path**, when CI publishing is broken: the release scripts still build and gate the
files, and only the upload is run by hand, by the maintainer. CircleCI keeps no downloadable copy
of the build job's files, so build them locally from a clean checkout of the release commit on
`main`, with its CI green.

1. Build and dry-run both indexes, in one shell session, as in
   [Dry-run a Python client release locally](#dry-run-a-python-client-release-locally). If CI
   already uploaded some files, the dry run must not report a different digest.
2. CircleCI does not show a stored token: create a **temporary** one on each index, scoped to the
   project `pidgey-client`, never to the account.
3. Leave only `twine` and its dependencies installed, so that no development dependency runs next
   to a typed token:

   ```bash
   poetry sync --only release
   ```

4. Upload **the files of step 1** to TestPyPI, typing the token when asked (never on the command
   line). `--skip-existing` completes a partial upload:

   ```bash
   poetry run twine upload --skip-existing --username __token__ \
     --repository-url https://test.pypi.org/legacy/ "$out"/*
   ```

5. In a clean virtualenv, install the version from TestPyPI and import `pidgey_client`.
   `--isolated` keeps a `pip.conf` or `PIP_*` variable from adding another index:

   ```bash
   python3 -m venv "$out.venv"
   "$out.venv/bin/pip" --isolated install --no-cache-dir --no-deps --only-binary=:all: \
     --index-url https://test.pypi.org/simple/ pidgey-client==X.Y.Z
   "$out.venv/bin/python" -I -c 'import pidgey_client'
   ```

6. Only if that passed, upload the same files to PyPI:

   ```bash
   poetry run twine upload --skip-existing --username __token__ \
     --repository-url https://upload.pypi.org/legacy/ "$out"/*
   ```

7. Check `pip install pidgey-client==X.Y.Z` in another clean virtualenv.
8. Delete the temporary tokens on both indexes.

The version's tag may be pushed afterwards, on the published commit: the publish jobs then upload
nothing, provided CI builds the same bytes.

## Yank a Python client release

A bad release made by the maintainer is **yanked and fixed forward, never deleted**: PyPI does
not allow a deleted filename to be used again. A yanked version is skipped by resolvers unless it
is pinned exactly, so yanking does not protect against a malicious file (see
[Rotate or revoke a PyPI token](#rotate-or-revoke-a-pypi-token)).

1. On pypi.org, as the maintainer: the project `pidgey-client` → **Manage** → **Releases** → the
   version's **Options** → **Yank**, with a reason.
2. [Release](#release-the-python-client) a patch version.

The one exception is a secret leaked inside an artifact: delete the release **and rotate the
leaked secret**, since deleting does not undo copies already downloaded.

## Rotate or revoke a PyPI token

Each index has its own token (see [variables.md](variables.md#pypi-contexts)).

- **Routine rotation:** create a new token on that index, scoped to `pidgey-client`, replace the
  variable in its context, then delete the old token on the index.
- **Leaked or suspected token:**
  1. Delete it on the index **first**, then create and store a new one.
  2. Check the project's release history and each version's file list, on both indexes, for
     versions or files nobody released. A file can be added to a genuine version, and installers
     may prefer it.
  3. **Delete** every file or release nobody released, and report it to `security@pypi.org`.
     Yanking is not enough: a yanked file still installs when its version is pinned with `==`,
     lockfiles included.
  4. If a genuine version was affected, [yank](#yank-a-python-client-release) it and release a
     patch.
  5. Check the account's security history.
