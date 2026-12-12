"""Python client library for the Pidgey email-delivery API."""

from ._client import PidgeyClient
from ._errors import PidgeyError
from ._version import __version__

__all__ = ["PidgeyClient", "PidgeyError", "__version__"]
