# Sending and Django

- Sending: `send` (keyword-only), every option and default, `integration` (needs Pidgey 0.7.0), the result and `replayed`, `timeout` / `total_timeout`, worst-case duration, name resolution not bounded, `close()` and the context manager, threads and `fork()`. No abort section.
- Django: installation and supported Django versions, `EMAIL_BACKEND` and `MAILERS`, `PIDGEY_*` settings and keyword overrides, integration selection, shared client (LRU of 8), switching from `smtp.EmailBackend`, refusals and `UnsupportedMessageError`, `fail_silently`, logging, partial delivery, timing per recipient.
- State that `base_url` and `integration` must not come from untrusted input, and that examples take the token from the environment or settings.

Move everything the package README says on these topics, without losing statements.

## Files to Change
- `docs/guides/pidgey-python/sending.md` — new
- `docs/guides/pidgey-python/django.md` — new
