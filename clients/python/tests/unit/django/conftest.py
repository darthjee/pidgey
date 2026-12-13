"""Configures Django once per process, for the tests of the backend only."""

import django
from django.conf import settings

# No apps and no database: each test sets its Pidgey settings with ``override_settings``.
if not settings.configured:
    settings.configure(EMAIL_BACKEND="pidgey_client.django.EmailBackend")
    django.setup()
