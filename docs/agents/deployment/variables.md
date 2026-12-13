# Variables

List every CircleCI variable the deploy, the npm publish and the PyPI publish use, what it holds
and its format.

## Where they live

- Every deploy variable lives **only** in the `pidgey-deploy` CircleCI context. None is set as
  a project variable, so jobs without a context (check jobs, build jobs) never see them. The
  npm publish uses at most one variable, `NPM_TOKEN`, only in the `pidgey-npm` context (see
  [npm context](#npm-context)). The PyPI publish uses one token per index, each only in its own
  context (see [PyPI contexts](#pypi-contexts)).
- The `pidgey-deploy` context is attached only to the deploy context jobs and restricted to
  semver-tag pipelines (see [pipeline.md](pipeline.md#context-restriction)).
- "Pass secrets to builds from forked pull requests" stays **off** in the project settings.
- Real values are never committed. The repository refers to them only by name, or by
  placeholders such as `<live>` and `<domain>`.

`CODACY_PROJECT_TOKEN` is the only project-level variable; it is used by the coverage upload,
not by the deploy or the publishing of packages.

## npm context

The `pidgey-npm` context holds either **no variable** or only `NPM_TOKEN`. It is attached only
to `publish_client` and `publish_cli`, with the restrictions in
[pipeline.md](pipeline.md#context-restriction). The context is the publish gate: its
restrictions decide who can publish, in both [modes](pipeline.md#npm-publish-chain).

| Variable | Holds | Format | Used by |
| --- | --- | --- | --- |
| `NPM_TOKEN` | Optional. An npm access token that can publish `pidgey-client` and `pidgey-cli`. Present and not empty selects **token mode**; unset or empty selects **OIDC mode** (trusted publishing). | A granular access token: read-write on `pidgey-client` and `pidgey-cli` only, "bypass 2FA" enabled, the shortest practical expiry. | `release_publish.sh`, through a `${NPM_TOKEN}` reference in the npmrc of `npm publish` (see [pipeline.md](pipeline.md#token-mode)). |

- `NPM_TOKEN` lives only in the `pidgey-npm` context, never as a project variable, so the pack
  jobs, which run third-party code, never get it. How to create, store and remove it:
  [operations.md](operations.md#set-up-token-publishing).
- Without `NPM_TOKEN` the context is empty and still needed: each package's
  [trusted publisher](pipeline.md#trusted-publisher) accepts only the ID token of a job that uses
  it.
- The ID token is not a CircleCI variable of the project: `release_publish.sh` requests it at
  publish time (see [pipeline.md](pipeline.md#id-token)).
- The identifiers of the trusted publishers are not variables either: they are committed in
  `clients/scripts/trust_setup.sh` (see
  [operations.md](operations.md#set-up-trusted-publishing)).
- "Pass secrets to builds from forked pull requests" stays off: with it, CircleCI would also
  create OIDC tokens for forked builds.

## PyPI contexts

`pidgey-testpypi` is attached only to `python_publish_testpypi`, and `pidgey-pypi` only to
`python_publish_pypi`, with the restrictions in
[pipeline.md](pipeline.md#context-restriction). The maintainer creates both, with their tokens,
for the first release (#355).

| Context | Variable | Holds | Used by |
| --- | --- | --- | --- |
| `pidgey-testpypi` | `TESTPYPI_API_TOKEN` | A TestPyPI API token scoped to the project `pidgey-client`. **Secret.** | `python_release_publish.sh --index testpypi`. |
| `pidgey-pypi` | `PYPI_API_TOKEN` | A PyPI API token scoped to the project `pidgey-client`. **Secret.** | `python_release_publish.sh --index pypi`. |

- Each context holds **only** its own variable. The publish script fails when the other index's
  variable is set, even to an empty value.
- Neither is ever a project variable, so the build job, which runs third-party code, never gets
  one.
- The tokens are **project-scoped**, never account-wide. They are long-lived; rotation and
  revocation are in [operations.md](operations.md#rotate-or-revoke-a-pypi-token).
- "Pass secrets to builds from forked pull requests" stays off.

## Deploy context variables

| Variable | Holds | Format | Used by |
| --- | --- | --- | --- |
| `SSH_HOST` | Host name of the production SSH server. | Host name. | Every SSH/rsync call. |
| `SSH_PORT` | SSH port of that server. | Number. The script defaults to `22` when unset. | Every SSH/rsync call. |
| `SSH_USER` | Host user the deploy logs in as; the same user PHP runs as. | User name. | Every SSH/rsync call. |
| `SSH_PRIVATE_KEY` | Private half of the dedicated deploy key. **Secret.** | One line, with each newline escaped as a literal `\n` (see below). | `generate_key_file`. |
| `SSH_KNOWN_HOSTS` | The host's public key, pinned for `StrictHostKeyChecking=yes`. Required: `deploy_setup` fails without it. | A single ED25519 `known_hosts` line (see below). | `deploy_setup` guard, `generate_key_file`. |
| `SSH_REMOTE_DIR` | Live folder: the release root whose `public/` the web directory serves (`<live>`). | Absolute path, no trailing slash. | `release`. |
| `SSH_REMOTE_TEMP_DIR` | Prefix of the staging folders; the script appends `-${CIRCLE_WORKFLOW_WORKSPACE_ID}`. | Absolute path, no trailing slash. | `upload`, `link`, `run`, `release`. |
| `REMOTE_HOME` | Home folder of the host user, under which the shared folder lives. | Absolute path, no trailing slash. | `link` (shared `.env` path). |
| `SHARED_DIR` | Shared folder, relative to `REMOTE_HOME`. | Relative path. | `link` (shared `.env` path). |
| `PHP_BIN` | PHP 8.4 CLI on the host. Scripts on the host never call a bare `php`, which may be another version. | Absolute path of the binary. | `run` (`bin/check-config`, `bin/migrate`). |

All variables except `SSH_PRIVATE_KEY` are not credentials, but they describe the host and are
kept private all the same.

Why the context and not project variables: project variables reach every job of every
pipeline, including branch pipelines anyone with push access can start. The restricted context
reaches only the context jobs of semver-tag pipelines.

### Deploy key

`SSH_PRIVATE_KEY` is the private half of a **dedicated** ed25519 key, used only for Pidgey's
deploy and authorized only for Pidgey's own host user. Its `authorized_keys` entry starts with
`restrict` (no port, agent or X11 forwarding, no pty). Rotation steps are in
[operations.md](operations.md#rotate-the-deploy-key).

Why: a leaked key can then reach only Pidgey's host user, and only to run commands and copy
files. There is no `from=` restriction because CircleCI's IP addresses are not stable.

### `SSH_PRIVATE_KEY` format

The CircleCI field is stored as **one line**: each newline of the key file is replaced by the
two characters `\n`. `generate_key_file` turns them back into newlines when it writes the key
file. To produce the value from a key file and copy it to the clipboard (macOS):

```bash
awk 'NR>1{printf "\\n"}{printf "%s",$0}' <key> | pbcopy
```

### `SSH_KNOWN_HOSTS` format

A single ED25519 line, as printed by:

```bash
ssh-keyscan -t ed25519 -p <port> <host>
```

Before saving it, check its fingerprint (`ssh-keygen -lf <file>`) against the one the host
reports for its own key; a mismatch means the scan did not reach the real host.

Why: `ssh-keyscan` trusts whatever answers on the network. Checking the fingerprint against the
host's own is what makes the pinned key, and `StrictHostKeyChecking=yes`, worth anything. The
value is not secret, but it is integrity-critical: replacing it would let a fake host receive
the deploy.

## App settings are not CircleCI variables

`SECRET_KEY`, `SMTP_ENCRYPTION_KEY`, `PREVIOUS_SMTP_ENCRYPTION_KEYS`, `DB_*`, `PHP_ENV`,
`USER_APPROVAL_REQUIRED`, `TRUSTED_PROXY_HOPS`, the SMTP transport keys
(`SMTP_CONNECT_TIMEOUT`, `SMTP_COMMAND_TIMEOUT`, `SMTP_TOTAL_TIMEOUT`, `SMTP_CA_FILE`,
`SMTP_EHLO_NAME`), the SMTP endpoint hardening keys (`SMTP_ALLOW_PRIVATE_HOSTS`,
`SMTP_TEST_MAX_ATTEMPTS`, `SMTP_TEST_WINDOW`), `LOG_LEVEL` and every
other setting the app reads live **only** in the shared `.env` on the host (see
[server.md](server.md#shared-env)). CI never sees them.
