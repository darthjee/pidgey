# Attempt a 502 SMTP_REJECTED

Stock Mailpit accepts every recipient, so `502 SMTP_REJECTED` needs an extra, ad-hoc SMTP sink. Try, in order, without editing any tracked file:

1. A throwaway Mailpit on the compose network started with `MP_SMTP_ALLOWED_RECIPIENTS` set to a regex that only matches `allowed@example.com` (for example `docker run -d --rm --network <compose network> --name mailpit-reject -e MP_SMTP_ALLOWED_RECIPIENTS='^allowed@example\.com$' axllent/mailpit:v1.32.0`). Create and activate a connection in organization A pointing at `mailpit-reject:1025`, send to `rejected@example.com`, and capture `22-smtp-rejected.txt`.
2. If that variable does not make Mailpit answer a 5xx to `RCPT`, try Mailpit chaos mode (`MP_ENABLE_CHAOS=true`, then `PUT /api/v1/chaos` with a recipient trigger and a 5xx code).
3. If neither works, set `SMTP_REJECTED=not-produced` with the reason in `env.txt`, and do not write `22-smtp-rejected.txt`.

Afterwards re-activate the `mailpit` connection on organization A and remove the throwaway container.

## Files to Change
- `.claude/state/issue-290/captures/22-smtp-rejected.txt` — created only if produced (gitignored).
- `.claude/state/issue-290/captures/env.txt` — `SMTP_REJECTED=` line.
