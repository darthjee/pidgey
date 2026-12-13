"""Configures Django once per process, for the tests of the backend only."""

import django
from django.conf import settings

# The same settings as the unit tests, which never run in the same session. The Pidgey
# settings are set by the test, with ``override_settings``.
if not settings.configured:
    settings.configure(EMAIL_BACKEND="pidgey_client.django.EmailBackend")
    django.setup()
