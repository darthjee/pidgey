"""The Django email backend."""

from __future__ import annotations

import logging
import re
from collections.abc import Sequence

from django.core.exceptions import ImproperlyConfigured
from django.core.mail.backends.base import BaseEmailBackend
from django.core.mail.message import EmailMessage

from pidgey_client import PidgeyError
from pidgey_client.django._mapping import Send, plan_batch
from pidgey_client.django._settings import _client_for

_log = logging.getLogger("pidgey_client.django")

# An error code is the server's text, so only one shaped like the API's is logged: no other
# can put a line or an address in the application's log.
_LOGGABLE_CODE = re.compile(r"[A-Z0-9_]{1,64}")


class EmailBackend(BaseEmailBackend):
    """Sends Django's email through Pidgey.

    Set ``EMAIL_BACKEND = "pidgey_client.django.EmailBackend"``, or name it as the
    ``BACKEND`` of a ``MAILERS`` entry (Django 6.1), and the ``PIDGEY_*`` settings. A
    keyword argument (or an ``OPTIONS`` entry) that is not ``None`` overrides its setting.
    There is none for the token: ``PIDGEY_TOKEN`` is its only source.

    ``integration`` is the slug of one of the token's linked integrations, sent with every
    request of the backend (Pidgey 0.7.0 or later). It is a keyword argument (or an
    ``OPTIONS`` entry) only, with no setting; ``None`` selects nothing.

    Raises ``ImproperlyConfigured`` for a missing or an invalid setting, and for an
    ``integration`` that is not a ``str``, whatever ``fail_silently`` is.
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
        integration: str | None = None,
        username: object = None,
        password: object = None,
        alias: str | None = None,
        _ignore_unknown_kwargs: object = None,
    ) -> None:
        # There is no ``**kwargs``, so ``token=`` is a ``TypeError``. The other names are
        # what Django passes on its own: ``username`` and ``password``, ``None`` unless
        # given, from ``send_mail`` and ``send_mass_mail`` of Django 5.2; ``alias`` and
        # ``_ignore_unknown_kwargs`` from a ``MAILERS`` entry of Django 6.1.
        if username is not None or password is not None:
            raise TypeError("pidgey_client.django takes no auth_user or auth_password")
        if integration is not None and not isinstance(integration, str):
            raise ImproperlyConfigured("integration must be a str or None")
        super().__init__(alias=alias)
        self._integration = integration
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

    def open(self) -> bool:
        """Nothing to open: the shared client connects when it sends."""
        return False

    def close(self) -> None:
        """Nothing to close: the client and its connections are shared with other backends."""

    def send_messages(self, email_messages: Sequence[EmailMessage] | None) -> int:
        """Sends one copy to each recipient and returns how many messages fully went out.

        Raises ``UnsupportedMessageError``, before any request, for a message Pidgey cannot
        carry. A failed request raises its ``PidgeyError`` and stops the batch, or, with
        ``fail_silently``, is logged and the sending goes on.
        """
        if not email_messages:
            return 0
        batch = plan_batch(email_messages)
        return sum(self._send_message(index, sends) for index, sends in enumerate(batch))

    def _send_message(self, index: int, sends: list[Send]) -> bool:
        """Whether there was a recipient and every one of them got the message."""
        delivered = bool(sends)
        for recipient, send in enumerate(sends):
            try:
                self._client.send(
                    to=send.to,
                    subject=send.subject,
                    text=send.text,
                    html=send.html,
                    integration=self._integration,
                )
            except PidgeyError as error:
                if not self.fail_silently:
                    raise
                delivered = False
                # Neither the error's message nor its traceback: they may quote the message.
                _log.warning(
                    "Pidgey send failed: code=%s status_code=%s possibly_sent=%s "
                    "message=%d recipient=%d",
                    error.code if _LOGGABLE_CODE.fullmatch(error.code) else "unrecognized",
                    error.status_code,
                    error.possibly_sent,
                    index,
                    recipient,
                )
        return delivered
