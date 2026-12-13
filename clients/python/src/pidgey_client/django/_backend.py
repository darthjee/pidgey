"""The Django email backend."""

from __future__ import annotations

from django.core.mail.backends.base import BaseEmailBackend

from pidgey_client.django._settings import _client_for


class EmailBackend(BaseEmailBackend):
    """Sends Django's email through Pidgey.

    Set ``EMAIL_BACKEND = "pidgey_client.django.EmailBackend"``, or name it as the
    ``BACKEND`` of a ``MAILERS`` entry (Django 6.1), and the ``PIDGEY_*`` settings. A
    keyword argument (or an ``OPTIONS`` entry) that is not ``None`` overrides its setting.
    There is none for the token: ``PIDGEY_TOKEN`` is its only source.

    Raises ``ImproperlyConfigured`` for a missing or an invalid setting, whatever
    ``fail_silently`` is.
    """

    def __init__(
        self,
        fail_silently: bool = False,
        *,
        base_url: str | None = None,
        timeout: float | None = None,
        total_timeout: float | None = None,
        max_retries: int | None = None,
        retry_delay: float | None = None,
        retry_ambiguous: bool | None = None,
        allow_insecure_http: bool | None = None,
        alias: str | None = None,
        _ignore_unknown_kwargs: object = None,
    ) -> None:
        # ``alias`` and ``_ignore_unknown_kwargs`` are what Django 6.1 adds for a
        # ``MAILERS`` entry. There is no ``**kwargs``, so ``token=`` is a ``TypeError``.
        super().__init__(alias=alias)
        # Set here, since Django 6.1 no longer does it for a subclass.
        self.fail_silently = fail_silently
        self._client = _client_for(
            {
                "base_url": base_url,
                "timeout": timeout,
                "total_timeout": total_timeout,
                "max_retries": max_retries,
                "retry_delay": retry_delay,
                "retry_ambiguous": retry_ambiguous,
                "allow_insecure_http": allow_insecure_http,
            }
        )
