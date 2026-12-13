"""A process-wide, fork-safe LRU cache of the clients the backends share.

A backend is built per ``send_mail``: a client of its own would pay a new connection for
every email. No key holds the token, only its keyed digest. The token is still in this module
in two places: inside the cached clients, each in the wrapper its ``PidgeyClient`` keeps, and,
bound to no name, in ``token_digest`` while the digest is computed.
"""

from __future__ import annotations

import hashlib
import hmac
import os
import secrets
import threading
from collections import OrderedDict

from pidgey_client import PidgeyClient
from pidgey_client._secret import _Secret

_SALT = secrets.token_bytes(32)


def token_digest(secret: _Secret) -> bytes:
    """The keyed digest of a held token, to tell clients apart without keeping it.

    Never raises, so a value the client refuses reaches the constructor, and no error report
    quotes a part of it: one that is not a ``str`` is held as ``""``, and ``surrogatepass``
    encodes what UTF-8 cannot.
    """
    return hmac.new(_SALT, secret.value().encode("utf-8", "surrogatepass"), hashlib.sha256).digest()


class _State:
    """The lock, the clients (least recently used first) and the process they belong to."""

    def __init__(self) -> None:
        self.lock = threading.Lock()
        self.entries: OrderedDict[tuple[object, ...], PidgeyClient] = OrderedDict()
        self.pid = os.getpid()


class _ClientCache:
    """At most ``capacity`` clients. The lock is held for the dict operations only."""

    capacity = 8

    def __init__(self) -> None:
        self._state = _State()

    def _current(self) -> _State:
        state = self._state
        if state.pid != os.getpid():
            # After a fork the inherited lock may be held for ever, and the connections of
            # the inherited clients are the parent's: drop both, without taking or closing.
            state = _State()
            self._state = state
        return state

    def get(self, key: tuple[object, ...]) -> PidgeyClient | None:
        """The client of ``key``, now the most recently used one, or ``None``."""
        state = self._current()
        with state.lock:
            try:
                client = state.entries.get(key)
            except TypeError:  # an unhashable option value, which the constructor refuses
                return None
            if client is not None:
                state.entries.move_to_end(key)
        return client

    def add(self, key: tuple[object, ...], client: PidgeyClient) -> PidgeyClient:
        """Keeps ``client``, unless ``key`` got one meanwhile, and returns the one kept.

        The redundant client, or the least recently used one past ``capacity``, is closed.
        """
        state = self._current()
        dropped = None
        with state.lock:
            kept = state.entries.setdefault(key, client)
            state.entries.move_to_end(key)
            if kept is not client:
                dropped = client
            elif len(state.entries) > self.capacity:
                _, dropped = state.entries.popitem(last=False)
        # Outside the lock, so that closing a socket never stalls the other threads.
        if dropped is not None:
            dropped.close()
        return kept


_CACHE = _ClientCache()
