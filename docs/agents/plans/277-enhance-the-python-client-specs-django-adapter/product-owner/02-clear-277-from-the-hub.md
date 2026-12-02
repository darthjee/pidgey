# Clear #277 from the hub

Update `docs/agents/specs/python-client.md` now that #277 is decided.

- `## Scope`, the "optional Django email backend" bullet: replace "Its details are pending" with a one-line summary: the `[django]` extra, `pidgey_client.django.EmailBackend`, Django 5.2 and later. Link it to `django.md#backend`.
- `## Scope`, the "Future message fields" bullet: replace "How the Django backend handles Django messages that carry them is pending" with the decided rule: several recipients are fanned out into one request per recipient, `from_email` is ignored, and `reply_to`, extra headers and attachments are refused. Link it to `django.md`.
- `## Pending decisions`:
  - Remove the `#277` row from the table.
  - In the paragraph about constraints handed on by #276, drop the "`total_timeout` as a possible Django setting (#277)" item, or reword it as decided (`PIDGEY_TOTAL_TIMEOUT`).
- `## Conventions` > **Conflicts**: replace "how the Django backend maps the rest is pending" with a link to the decided mapping in `django.md`.
- `## Files` table: update the `django.md` row's description if needed (settings, message mapping, send semantics, Django versions, tests).

## Files to Change
- `docs/agents/specs/python-client.md` — remove #277's pending row and every "pending" mention of the Django backend.
