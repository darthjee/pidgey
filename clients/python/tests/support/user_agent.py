"""The ``User-Agent`` format the server reads the client and its version from."""

import re

# The product name is a literal, not read from the library: the server matches it as written.
_USER_AGENT = re.compile(
    r"pidgey-client-python/(?P<version>[0-9]+\.[0-9]+\.[0-9]+[A-Za-z0-9.+\-]*)"
)
_MAX_VERSION_LENGTH = 32


def assert_recognized_user_agent(value: str | None) -> None:
    """Fails unless the server would log ``value`` as ``python`` with its version."""
    assert value is not None, "no User-Agent was sent"
    match = _USER_AGENT.fullmatch(value)
    assert match is not None, f"unrecognized User-Agent: {value!r}"
    assert len(match["version"]) <= _MAX_VERSION_LENGTH, f"version too long: {value!r}"
