# Django: token, debug reports and client reuse

In `docs/agents/specs/python-client/django.md`, apply the issue's topics 4–6:

- **`### Settings`:** the table row "token setting | required, named by #283" becomes
  `PIDGEY_TOKEN | required | token`; the "The token override is #283's" sentence becomes the
  `get_connection(token=...)` override; add to **Rejected** reading `os.environ` in the backend and
  a `PIDGEY_TOKEN_FILE` setting.
- **Scope paragraph** (the "Not owned here" list near line 56): drop the #283 bullet or turn it
  into a pointer to the decided section.
- **`open()` / `close()`** (near line 198) and the `connection=` edge case (near line 215): state
  the process-wide client cache — `open()` and `close()` do not open or close the shared client's
  connections; `connection=` reuse still works.
- **`## Security and performance`:** replace the **Pending decision** with: no environment
  fallback (the settings module reads the environment); `SafeExceptionReporterFilter` masks
  `PIDGEY_TOKEN` by name; `@sensitive_variables("token")` on the backend's `__init__`; the backend
  never stores the raw token and `repr(backend)` shows no option values; the process-wide client
  cache keyed by the resolved options and a SHA-256 digest of the token (lock-guarded,
  `override_settings` gives a new key); each with its **Rejected** alternatives. Drop "(the points
  not owned by #283)" from the existing **Decision** heading.
- **`### Testing`** (django.md's own list, if present): add the Django cases of topic 12.

## Files to Change
- `docs/agents/specs/python-client/django.md` — settings table and override, scope paragraph,
  `open()`/`close()` and `connection=` lines, `## Security and performance`, testing list.
