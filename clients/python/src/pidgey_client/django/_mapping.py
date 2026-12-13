"""From Django messages to requests: one ``send`` per distinct recipient.

v1 carries ``to``, ``subject``, ``text`` and ``html``; anything else a message holds is
refused, never dropped, except the display names, ``from_email`` and ``encoding``.
"""

from __future__ import annotations

import re
from collections.abc import Iterable
from typing import NamedTuple

from django.core.mail.message import EmailMessage

# The two bodies v1 carries, by the MIME type of an alternative.
_KINDS = {"text/plain": "plain", "text/html": "html"}
# A recipient is full-matched, never rewritten: the address sent is a slice of what was
# written. Dots and non-ASCII stay in it, for the API to judge.
_QUOTED_LOCAL = r'"(?:\\[ -~]|[^"\\\x00-\x1f\x7f])*"'
_ATOMS = r'[^\x00-\x20\x7f"(),:;<>@\[\\\]]+'
_LITERAL = r"\[[^\x00-\x20\x7f\[\\\]]*\]"
_ADDRESS = rf"((?:{_QUOTED_LOCAL}|{_ATOMS})@(?:{_ATOMS}|{_LITERAL}))"
# A display name, which is dropped: quoted strings, and no , : ; < > @ \ outside them.
_NAME = r'(?:"(?:\\.|[^"\\])*"|[^"\\,:;<>@])*'
# Spaces, tabs and at most one comment, not nested.
_TAIL = r"[ \t]*(?:\([^()\\]*\)[ \t]*)?"
_BARE = re.compile(rf"[ \t]*{_ADDRESS}{_TAIL}")
_ANGLE = re.compile(rf"{_NAME}<{_ADDRESS}>{_TAIL}")


class UnsupportedMessageError(ValueError):
    """A message of the batch holds something Pidgey cannot send.

    Raised before any request, whatever ``fail_silently`` is. The message names the field
    and the message's index in the batch, never an address or the content.
    """


class Send(NamedTuple):
    """The arguments of one ``PidgeyClient.send``."""

    to: str
    subject: str
    text: str | None
    html: str | None


def _refusal(index: int, reason: str) -> UnsupportedMessageError:
    return UnsupportedMessageError(f"Message {index} of the batch: {reason}.")


def _bare_address(recipient: object) -> str | None:
    """The address of a recipient without its name, or ``None`` if it is not exactly one."""
    pair = isinstance(recipient, tuple) and len(recipient) == 2
    parts: tuple[object, ...] = recipient if pair else (recipient,)  # type: ignore[assignment]
    if any(isinstance(part, list | tuple | bytes | bytearray) for part in parts):
        return None
    texts = [str(part) for part in parts]  # lazy strings included
    # A name or a comment could hold one and still match.
    if any("\r" in text or "\n" in text for text in texts):
        return None
    match = _BARE.fullmatch(texts[-1]) or _ANGLE.fullmatch(texts[-1])
    return match[1] if match else None


def _recipients(message: EmailMessage, index: int) -> list[str]:
    """``to``, ``cc``, then ``bcc``, without duplicates."""
    distinct: dict[tuple[str, str], str] = {}
    for recipient in message.recipients():
        address = _bare_address(recipient)
        if address is None:
            raise _refusal(index, "a recipient in to, cc or bcc is not a single email address")
        # The local part is case-sensitive, the domain is not. Only an ASCII domain is
        # folded: ``lower`` turns the Kelvin sign into ``k``, which is another domain.
        local, _, domain = address.rpartition("@")
        distinct.setdefault((local, domain.lower() if domain.isascii() else domain), address)
    return list(distinct.values())


def _text(value: object, field: str, index: int) -> str:
    """A body as a ``str``; bytes must be UTF-8, as the request is."""
    if value is None:
        return ""
    # ``str`` of a ``memoryview`` is its address in memory, not what it holds.
    if not isinstance(value, bytes | bytearray | memoryview):
        return str(value)
    try:
        return bytes(value).decode("utf-8")
    except UnicodeDecodeError:
        pass
    # Outside the ``except`` block: that error holds the content.
    raise _refusal(index, f"{field} holds bytes that are not UTF-8")


def _bodies(message: EmailMessage, index: int) -> tuple[str | None, str | None]:
    """``text`` and ``html``, from the body and at most one alternative of the other type."""
    subtype = message.content_subtype
    if subtype not in _KINDS.values():
        raise _refusal(index, "content_subtype must be plain or html")
    bodies = {subtype: _text(message.body, "body", index)}
    # Only ``EmailMultiAlternatives`` has them.
    for content, mimetype in getattr(message, "alternatives", None) or []:
        kind = _KINDS.get(str(mimetype).partition(";")[0].strip().lower())
        if kind is None or kind in bodies:
            raise _refusal(
                index, "alternatives may only add one text/plain or text/html to the body"
            )
        bodies[kind] = _text(content, "alternatives", index)
    return bodies.get("plain"), bodies.get("html")


def _plan(message: EmailMessage, index: int) -> list[Send]:
    for field in ("attachments", "reply_to", "extra_headers"):
        if getattr(message, field):
            raise _refusal(index, f"{field} is not supported")
    text, html = _bodies(message, index)
    subject = str(message.subject)
    return [Send(to, subject, text, html) for to in _recipients(message, index)]


def plan_batch(email_messages: Iterable[EmailMessage]) -> list[list[Send]]:
    """The requests of each message; empty for a message without recipients.

    Every message is checked before this returns, so a refused one means no request at all.
    """
    return [_plan(message, index) for index, message in enumerate(email_messages)]
