"""The options of the backend: the flat ``PIDGEY_*`` settings and the keyword overrides.

Django's ``EMAIL_*`` settings are never read.
"""

from __future__ import annotations

from collections.abc import Mapping
from typing import Any

from django.conf import settings
from django.core.exceptions import ImproperlyConfigured

from pidgey_client import PidgeyClient, PidgeyError

# Option of ``PidgeyClient`` -> setting. The token is not here: its setting is the only
# source, so it has no keyword override.
_SETTINGS = {
    "base_url": "PIDGEY_BASE_URL",
    "timeout": "PIDGEY_TIMEOUT",
    "total_timeout": "PIDGEY_TOTAL_TIMEOUT",
    "max_retries": "PIDGEY_MAX_RETRIES",
    "retry_delay": "PIDGEY_RETRY_DELAY",
    "retry_ambiguous": "PIDGEY_RETRY_AMBIGUOUS",
    "allow_insecure_http": "PIDGEY_ALLOW_INSECURE_HTTP",
}
_ABSENT = object()


def _required(name: str) -> ImproperlyConfigured:
    return ImproperlyConfigured(f"The {name} setting is required by pidgey_client.django.")


def _client_for(overrides: Mapping[str, object]) -> PidgeyClient:
    """The client of the settings, with every override that is not ``None`` winning.

    An absent setting is not passed on, so the defaults are those of ``PidgeyClient``.
    Raises ``ImproperlyConfigured`` for a missing or an invalid value.
    """
    options: dict[str, Any] = {}
    for option, name in _SETTINGS.items():
        value = overrides.get(option)
        if value is None:
            value = getattr(settings, name, _ABSENT)
        if value is not _ABSENT:
            options[option] = value
    if options.get("base_url") in (None, ""):
        raise _required("PIDGEY_BASE_URL")
    # The token is never bound to a name here: it goes straight to the client.
    if getattr(settings, "PIDGEY_TOKEN", None) in (None, ""):
        raise _required("PIDGEY_TOKEN")
    try:
        return PidgeyClient(token=settings.PIDGEY_TOKEN, **options)
    except PidgeyError as error:
        # The constructor only refuses configurations, and names neither token nor URL.
        raise ImproperlyConfigured(f"Invalid Pidgey email settings: {error.message}") from error
