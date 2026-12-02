# Capture the scenarios

Run scenarios `01` to `21` from the table in [plan.md](../plan.md#shared-contracts), in order, and save each as `NN-<slug>.txt` in the capture directory.

- Every command is a single `curl -sS -i` invocation against `$BASE_URL`, with the real token at run time. Save the command with the token value written as `$PIDGEY_TOKEN` (or `$PIDGEY_NOCONN_TOKEN`, `$PIDGEY_REVOKED_TOKEN`) so the transcript never contains a real secret.
- Redact the `access_token` cookie value to `<redacted>` and any plain token in a response body (`apiToken.token`) to `pdg_example…` before saving; keep everything else verbatim.
- For `20-too-large`, generate the body with a shell expression and save that expression as the command, not the payload.
- For `21-openapi`, save the status code and only the first 10 lines of the body.
- After `06-send-text`, confirm in Mailpit (`http://localhost:8025/api/v1/messages`) that the message arrived, and append that single fact (`delivered to mailpit: yes`) at the end of the file.
- If a response differs from the "Expected" column, keep the real response and add a `NOTE:` line at the end of the file explaining the difference; do not "fix" the transcript.

## Files to Change
- `.claude/state/issue-290/captures/01-login.txt` … `21-openapi.txt` — created (gitignored, not committed).
