# Infra Plan: Add API usage guides for third-party clients

Main plan: [plan.md](plan.md)

## Shared contracts

Produces the capture directory `.claude/state/issue-290/captures/`, its `env.txt`, and one `NN-<slug>.txt` per scenario, in the exact shape and with the exact slugs listed in [plan.md](plan.md#shared-contracts). Commits nothing.

## Steps

- [01 — Bring up and seed the stack](infra/01-bring-up-and-seed.md)
- [02 — Capture the scenarios](infra/02-capture-scenarios.md)
- [03 — Attempt a 502 SMTP_REJECTED](infra/03-smtp-rejected.md)

## Notes

- Use `clients/scripts/integration_seed.mjs` as the reference for the seed sequence; do not modify it.
- Do not commit any compose, Makefile or `.env` change for this issue. Anything needed (approval off, an extra Mailpit) is done ad hoc on the command line.
- Leave the stack running at the end so `product-owner` can re-run a request if a transcript is unclear; note in `env.txt` how to stop it (`make dev-down` or `docker compose down`).
