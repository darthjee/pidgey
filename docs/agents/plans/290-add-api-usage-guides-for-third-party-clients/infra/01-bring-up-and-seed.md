# Bring up and seed the stack

Bring up the dev stack and create the data every scenario needs, starting from an empty database.

1. `docker compose run --rm app composer install` if `source/vendor/` is missing, then `make migrate`, then start the stack with approval disabled so the registered users are approved: run the services of `make dev-up` (`app mysql mailpit`; `phpmyadmin` and `frontend_dev` are not needed) with `USER_APPROVAL_REQUIRED=false` set for `app` (for example a one-off `docker compose run -d --service-ports -e USER_APPROVAL_REQUIRED=false app`, or exporting it where compose reads it — whatever works without editing a tracked file). Wait for `GET http://localhost:8080/health.json` to answer `200`.
2. Organization A (the sending one), following `clients/scripts/integration_seed.mjs`: `POST /auth/register.json` with `{username,email,password,organizationName}` (use `bob` / `bob@example.com` / `s3cretpass` / `Example Shop`), keep the `access_token` cookie, `POST /smtp-connections.json` with host `mailpit`, port `1025`, encryption `none`, a `fromAddress` on `example.com`, then `POST /smtp-connections/:id/activate.json`.
3. Organization B (no connection): register a second user and organization, create a `send` token, and activate nothing.
4. In organization A create one extra token and revoke it (it becomes `REVOKED_TOKEN`); the revoke itself is captured in step 02, so only create it here if step 02 does not.
5. Write `env.txt` as specified in [plan.md](../plan.md#shared-contracts).

## Files to Change
- `.claude/state/issue-290/captures/env.txt` — created (gitignored, not committed).
