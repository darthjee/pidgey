# README and as-built docs

Document the backend in the same change set.

- `clients/python/README.md`, a new `## Django` section:
  - installation (`pip install "pidgey-client[django]"`), `EMAIL_BACKEND = "pidgey_client.django.EmailBackend"`, the `PIDGEY_*` settings table with defaults, and `PIDGEY_TOKEN = os.environ["PIDGEY_TOKEN"]` in the settings module;
  - the "switching from `smtp.EmailBackend`" differences: `From:` comes from the server (set `DEFAULT_FROM_EMAIL` to the same value), display names are dropped, several recipients become separate copies with no `Cc:`, attachments, `reply_to` and extra headers are refused, IDN domains are refused, and the exceptions are `PidgeyError`;
  - partial delivery when `fail_silently=False`, and the fan-out cost (*n* recipients mean *n* sequential requests, each bounded by `PIDGEY_TOTAL_TIMEOUT`).
- `docs/agents/clients/python.md`:
  - status line: the Django backend is built, and client reuse comes with #363;
  - the `Modules` table: `django/__init__.py`, `django/_settings.py`, `django/_mapping.py`, `django/_backend.py`;
  - the dev dependency table: `django` and `django-stubs`, split by Python version;
  - any as-built facts found during implementation, including the stopgap `close()` in `send_messages` until #363.

Relies on: [django.md > Compatibility](../../../specs/python-client/django.md#compatibility).

## Files to Change
- `clients/python/README.md` — the Django section.
- `docs/agents/clients/python.md` — status, modules, dev dependencies, as-built facts.
