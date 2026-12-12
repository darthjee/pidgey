"""The single error class of the client, and the client-local codes."""

from __future__ import annotations

from collections.abc import Callable
from typing import TYPE_CHECKING, Any

if TYPE_CHECKING:
    from ._types_v1 import SmtpReply

CLIENT_CONFIGURATION = "CLIENT_CONFIGURATION"
NETWORK_ERROR = "NETWORK_ERROR"
INVALID_RESPONSE = "INVALID_RESPONSE"


class PidgeyError(Exception):
    """Every failure of ``send`` and every configuration mistake.

    Branch on ``code``: it is the API's error code, or one of the client-local
    ``CLIENT_CONFIGURATION``, ``NETWORK_ERROR`` and ``INVALID_RESPONSE``.
    ``possibly_sent`` is ``True`` when the message may have been delivered.
    """

    def __init__(
        self,
        *,
        code: str,
        message: str,
        possibly_sent: bool = False,
        status_code: int | None = None,
        details: Any | None = None,
        smtp: SmtpReply | None = None,
        body: str | None = None,
        body_truncated: bool = False,
    ) -> None:
        super().__init__(message)
        self.code = code
        self.message = message
        self.possibly_sent = possibly_sent
        self.status_code = status_code
        self.details = details
        self.smtp = smtp
        self.body = body
        self.body_truncated = body_truncated

    def __str__(self) -> str:
        return self.message

    def __repr__(self) -> str:
        return f"PidgeyError(code={self.code!r}, message={self.message!r})"

    def __reduce__(
        self,
    ) -> tuple[Callable[..., BaseException], tuple[Any, ...], dict[str, Any]]:
        return _rebuild, (type(self), self.message), dict(vars(self))


def _rebuild(cls: type[PidgeyError], message: str) -> BaseException:
    """Unpickles a ``PidgeyError`` without its keyword-only constructor.

    The attributes (and any note added to the error) are restored from the state.
    """
    return cls.__new__(cls, message)


def _clear_chain(
    error: BaseException,
    *,
    keep: BaseException | None = None,
    redact: Callable[[str], str] = str,
) -> None:
    """Drops the frames of an exception and of its whole ``__cause__``/``__context__`` chain.

    The frames of ``http.client`` hold the ``Authorization`` header. ``keep`` is
    an exception the caller was already handling: it and its chain are left
    alone. ``redact`` rewrites the strings of each message and attribute, for a
    server that echoes the request where ``http.client`` quotes it (the status
    line).
    """
    seen = {id(keep)}
    pending: list[BaseException | None] = [error]
    while pending:
        current = pending.pop()
        if current is None or id(current) in seen:
            continue
        seen.add(id(current))
        current.__traceback__ = None
        current.args = tuple(redact(arg) if isinstance(arg, str) else arg for arg in current.args)
        for name, value in list(vars(current).items()):
            if isinstance(value, str):
                setattr(current, name, redact(value))
        pending += (current.__cause__, current.__context__)
