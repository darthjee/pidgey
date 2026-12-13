"""Django email backend for Pidgey, installed with ``pidgey-client[django]``.

``pidgey_client`` never imports this package, so the library works without Django.
"""

try:
    import django  # noqa: F401 - only to fail early, with a hint
except ImportError as error:
    raise ImportError(
        'pidgey_client.django needs Django: install "pidgey-client[django]"'
    ) from error

from pidgey_client.django._backend import EmailBackend
from pidgey_client.django._mapping import UnsupportedMessageError

__all__ = ["EmailBackend", "UnsupportedMessageError"]
