# Deployment

Describe the production deployment **as implemented** (release `0.1.0`,
`darthjee/scripts:0.12.0`) and the npm and PyPI publishing of the client packages. These docs are
the deployment reference.
New deployment requirements are written in GitHub issues and their plans, and these docs
are updated in the same change that ships a deployment change (see
[contributing.md](contributing.md#deployment-changes)).

| File | Content |
| --- | --- |
| [pipeline.md](deployment/pipeline.md) | CircleCI check jobs, CI database access and Codacy, deploy chain, tag filters, npm publish chain, its scripts, its token and OIDC modes and the trusted publisher, PyPI publish chain, its executor and scripts, the `pidgey-deploy`, `pidgey-npm`, `pidgey-testpypi` and `pidgey-pypi` contexts and their restrictions, `serial-group`, `SSH_KNOWN_HOSTS` guard, deploy-script actions and version, exclude list and what ships, logs, who can deploy and publish. |
| [variables.md](deployment/variables.md) | Every variable of the `pidgey-deploy` context, what it holds and its value format; why the `pidgey-npm` context holds none; the PyPI contexts and their tokens; the deploy key and host key. |
| [server.md](deployment/server.md) | Host folders (live, staging, shared), the `config/.env` link, the web directory, the shared `.env`, host requirements, the database users and HTTPS. |
| [operations.md](deployment/operations.md) | Releasing (with `scripts/release.sh` or by hand), rerunning, rotating keys, recovering a broken swap and removing stale staging folders; setting up token or trusted publishing and switching between them, releasing, dry-running, rerunning and troubleshooting a client publish, publishing a client release by hand, deprecating and unpublishing the client packages; setting up PyPI publishing, releasing, dry-running, rerunning, publishing by hand and yanking the Python client, rotating or revoking its tokens. |
| [known-gaps.md](deployment/known-gaps.md) | What the current deployment and npm and PyPI publishing do not cover yet, and where each gap is tracked. |
