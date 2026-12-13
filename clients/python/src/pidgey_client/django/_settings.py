"""The options of the backend: the flat ``PIDGEY_*`` settings and the keyword overrides.

Django's ``EMAIL_*`` settings are never read.
"""

from __future__ import annotations

from collections.abc import Mapping
from itertools import filterfalse
from typing import Any

from django.conf import settings
from django.core.exceptions import ImproperlyConfigured
from django.views.decorators.debug import sensitive_variables

from pidgey_client import PidgeyClient, PidgeyError
from pidgey_client._secret import _Secret
from pidgey_client.django._cache import _CACHE, token_digest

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


@sensitive_variables()
def _client_for(overrides: Mapping[str, object]) -> PidgeyClient:
    """The shared client of the settings, with every override that is not ``None`` winning.

    An absent setting is not passed on, so the defaults are those of ``PidgeyClient``.
    The same resolved options and token give the same client.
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
    # The one read of the token, so that the value checked, digested and sent is the same.
    # It is bound to no name, which holds even with ``DEBUG`` on, where
    # ``@sensitive_variables`` hides nothing; a missing one (``None`` or ``""``) gets no wrapper.
    present = filterfalse((None, "").__contains__, [getattr(settings, "PIDGEY_TOKEN", None)])
    secret = next(map(_Secret, present), None)
    if secret is None:
        raise _required("PIDGEY_TOKEN")
    # Each value with its type: ``1``, ``1.0`` and ``True`` are equal, and a value the
    # constructor refuses must not find the client of one it accepts.
    values = (options.get(option, _ABSENT) for option in _SETTINGS)
    key = (*((type(value), value) for value in values), token_digest(secret))
    client = _CACHE.get(key)
    if client is not None:
        return client
    try:
        client = PidgeyClient(token=secret.value(), **options)
    except PidgeyError as error:
        # The constructor only refuses configurations, and names neither token nor URL.
        raise ImproperlyConfigured(f"Invalid Pidgey email settings: {error.message}") from error
    return _CACHE.add(key, client)
