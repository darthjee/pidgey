# Write the Django backend decisions

Rewrite `docs/agents/specs/python-client/django.md` so it holds the decided design, following the issue's **Solution** section.

- **Keep** `## Decided` and update it with the extra's name, the module path and the Django floor.
- **Replace** the `## Backend` section's **Pending decision** (#277) marker with the decisions. Split them into subsections where that helps readability, for example `### Packaging and versions`, `### Settings`, `### Message mapping` (with the table), `### Sending` (`send_messages`, `fail_silently`, partial failures, refusal before any request), `### Testing` (the required cases handed to #279 and #281, the with/without-Django checks and the Django matrix) and `### Compatibility` (the differences from `smtp.EmailBackend` that the README lists, and what changes when the API gains a field). Each gets a **Decision:** and, where the issue lists them, **Rejected:** items with their reasons.
- Keep the anchor `#backend` working: keep the `## Backend` heading, because other files link to it.
- **`## Security and performance`:** add the decided points not owned by #283:
  - logging to the `pidgey_client.django` logger at `WARNING`, never an address, subject, body or token;
  - the fan-out cost of *n* × `PIDGEY_TOTAL_TIMEOUT`;
  - `From:` spoofing being impossible.

  Leave #283's **Pending decision** marker exactly as it is.
- The settings table lists the token setting as "named by #283".

## Files to Change
- `docs/agents/specs/python-client/django.md` — the Backend decisions replace the #277 marker; `## Decided` and `## Security and performance` get the extra points.
