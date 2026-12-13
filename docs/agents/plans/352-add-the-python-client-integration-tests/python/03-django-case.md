# Django case

The only end-to-end proof of the Django backend, the first consumer's path.

- `clients/python/tests/integration/django/__init__.py` — empty package.
- `clients/python/tests/integration/django/conftest.py` — mirror `tests/unit/django/conftest.py`: `if not settings.configured: settings.configure(EMAIL_BACKEND="pidgey_client.django.EmailBackend"); django.setup()`.
- `clients/python/tests/integration/django/test_backend.py` — one test. Inside `django.test.override_settings(PIDGEY_BASE_URL=env.url, PIDGEY_TOKEN=env.token, PIDGEY_ALLOW_INSECURE_HTTP=True, PIDGEY_MAX_RETRIES=0)`, call `django.core.mail.send_mail(subject, "Hello from the Django integration test.", None, ["integration@example.com"])` with a unique subject. Assert it returns `1`, then `wait_for_message` finds exactly one message.

The token comes from the session seed fixture, never a file or environment variable. Check the backend's setting names in `src/pidgey_client/django/_settings.py`, and how it handles a `None` `from_email` (if it requires a sender, pass `"noreply@example.com"`).

The `clients_python` service runs Python 3.12, so this runs on Django 6.1. The 5.2 floor stays covered by the unit matrix only.

## Files to Change

- `clients/python/tests/integration/django/__init__.py` — new, empty.
- `clients/python/tests/integration/django/conftest.py` — new: Django settings bootstrap.
- `clients/python/tests/integration/django/test_backend.py` — new: the `send_mail` case.
