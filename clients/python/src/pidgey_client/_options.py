"""Validation of the options of the client and of the arguments of ``send``.

Every refusal is a ``PidgeyError`` with code ``CLIENT_CONFIGURATION`` whose
message names the reason and never holds the token, the URL or the key.
"""

from __future__ import annotations

import ipaddress
import json
import math
import re
from typing import NamedTuple
from urllib.parse import SplitResult, urlsplit

from ._errors import CLIENT_CONFIGURATION, PidgeyError

_VISIBLE_ASCII = re.compile(r"[\x21-\x7E]+")
_IDEMPOTENCY_KEY = re.compile(r"[\x21-\x7E]{1,255}")
_DEFAULT_PORTS = {"http": 80, "https": 443}
_LOOPBACK_V4 = ipaddress.ip_network("127.0.0.0/8")
_LOOPBACK_V6 = ipaddress.ip_address("::1")


class BaseUrl(NamedTuple):
    """The parts of a validated ``base_url``; ``url`` has no trailing slash."""

    url: str
    scheme: str
    host: str
    port: int
    path: str


def _fail(reason: str) -> PidgeyError:
    return PidgeyError(code=CLIENT_CONFIGURATION, message=reason)


def _split(url: str) -> tuple[SplitResult, int | None] | None:
    try:
        parts = urlsplit(url)
        return parts, parts.port
    except ValueError:
        return None


def _is_loopback(host: str) -> bool:
    if host == "localhost":
        return True
    try:
        address = ipaddress.ip_address(host)
    except ValueError:
        return False
    return address in _LOOPBACK_V4 or address == _LOOPBACK_V6


def parse_base_url(base_url: object, allow_insecure_http: object) -> BaseUrl:
    """Validates ``base_url`` and applies the cleartext rule, with no DNS lookup."""
    check_bool("allow_insecure_http", allow_insecure_http)
    if not isinstance(base_url, str) or not _VISIBLE_ASCII.fullmatch(base_url):
        raise _fail("base_url must be a str of visible ASCII characters")
    split = _split(base_url)
    if split is None:
        raise _fail("base_url is not a valid URL or has an invalid port")
    parts, port = split
    host = parts.hostname
    if parts.scheme not in _DEFAULT_PORTS:
        raise _fail("base_url must be an http or https URL")
    if not host:
        raise _fail("base_url must have a host")
    if "@" in parts.netloc:
        raise _fail("base_url must not hold a user or a password")
    if "?" in base_url or "#" in base_url:
        raise _fail("base_url must not have a query or a fragment")
    if parts.scheme == "http" and not allow_insecure_http and not _is_loopback(host):
        raise _fail(
            "an http base_url on a non-loopback host sends the token in clear text; "
            "use https or set allow_insecure_http=True"
        )
    return BaseUrl(
        url=base_url.rstrip("/"),
        scheme=parts.scheme,
        host=host,
        port=_DEFAULT_PORTS[parts.scheme] if port is None else port,
        path=parts.path.rstrip("/"),
    )


def check_bool(name: str, value: object) -> None:
    """Accepts ``True`` and ``False`` only: ``1`` is refused."""
    if type(value) is not bool:
        raise _fail(f"{name} must be a bool")


def check_retries(max_retries: object) -> None:
    """A non-negative ``int`` that is not a ``bool``."""
    if type(max_retries) is bool or not isinstance(max_retries, int) or max_retries < 0:
        raise _fail("max_retries must be a non-negative int")


def check_seconds(name: str, value: object, *, allow_zero: bool = False) -> None:
    """A finite ``int`` or ``float`` that is positive (or zero), and not a ``bool``."""
    if (
        type(value) is bool
        or not isinstance(value, int | float)
        or not 0 <= value < math.inf
        or (value == 0 and not allow_zero)
    ):
        sign = "non-negative" if allow_zero else "positive"
        raise _fail(f"{name} must be a finite, {sign} number of seconds")


def check_idempotency_key(key: object) -> None:
    """The server's format; the key is never echoed."""
    if not isinstance(key, str) or not _IDEMPOTENCY_KEY.fullmatch(key):
        raise _fail("idempotency_key must be 1 to 255 visible ASCII characters")


def _encode(fields: dict[str, str]) -> bytes | None:
    try:
        return json.dumps(fields, ensure_ascii=False).encode("utf-8")
    except UnicodeEncodeError:
        return None


def build_body(**fields: object) -> bytes:
    """The JSON request body, without the fields that are ``None``.

    Only the types are checked: the API stays the only validator of the values.
    """
    present: dict[str, str] = {}
    for name, value in fields.items():
        if value is None:
            continue
        if not isinstance(value, str):
            raise _fail(f"{name} must be a str or None")
        present[name] = value
    body = _encode(present)
    if body is None:
        raise _fail("the message holds characters that cannot be encoded as UTF-8")
    return body
