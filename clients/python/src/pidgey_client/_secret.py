"""The wrapper that is the only holder of the API token."""

from __future__ import annotations

import json
import re
from typing import NoReturn, SupportsIndex
from urllib.parse import quote

_VALID = re.compile(r"[\x21-\x7E]{16,}")
_HEX_ESCAPE = re.compile(r"%[0-9A-F]{2}")
REDACTED = "[redacted]"


def _redaction_forms(value: str) -> tuple[str, ...]:
    """The forms a response may echo the token in, longest first."""
    escaped = json.dumps(value)[1:-1]
    encoded = quote(value, safe="")
    forms = {
        value,
        escaped,
        escaped.replace("/", "\\/"),
        encoded,
        _HEX_ESCAPE.sub(lambda match: match.group().lower(), encoded),
    }
    return tuple(sorted(forms, key=len, reverse=True))


class _Secret:
    """Holds the token; shows ``[redacted]`` and can be neither copied nor pickled."""

    __slots__ = ("_forms", "_value")

    def __init__(self, token: object) -> None:
        # Never raises: the constructor of the client does, with only this wrapper as a local.
        self._value = token.strip() if isinstance(token, str) else ""
        self._forms = _redaction_forms(self._value) if self.is_valid() else ()

    def is_valid(self) -> bool:
        """Whether the token is at least 16 visible ASCII characters."""
        return _VALID.fullmatch(self._value) is not None

    def value(self) -> str:
        """The token, only to build the header inline."""
        return self._value

    def redact(self, text: str) -> str:
        """``text`` without the token, in any of its known forms."""
        for form in self._forms:
            text = text.replace(form, REDACTED)
        return text

    def __repr__(self) -> str:
        return REDACTED

    def __reduce__(self) -> NoReturn:
        raise TypeError("the token cannot be pickled or copied")

    def __reduce_ex__(self, protocol: SupportsIndex) -> NoReturn:
        raise TypeError("the token cannot be pickled or copied")

    def __copy__(self) -> NoReturn:
        raise TypeError("the token cannot be pickled or copied")

    def __deepcopy__(self, memo: object) -> NoReturn:
        raise TypeError("the token cannot be pickled or copied")
