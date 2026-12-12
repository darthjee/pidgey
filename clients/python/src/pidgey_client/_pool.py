"""A small, lock-protected and fork-safe pool of idle connections."""

from __future__ import annotations

import os
import select
import socket
import threading
from collections.abc import Callable
from http.client import HTTPConnection
from typing import NamedTuple

MAX_IDLE = 10


class _PoolState:
    """The lock, the idle connections and the process they belong to."""

    def __init__(self) -> None:
        self.lock = threading.Lock()
        self.idle: list[HTTPConnection] = []
        self.pid = os.getpid()
        self.generation = 0


class _Lease(NamedTuple):
    """A connection taken from the pool, to give back or to close."""

    connection: HTTPConnection
    state: _PoolState
    generation: int


def _is_stale(sock: socket.socket) -> bool:
    """Whether an idle socket is readable: the server closed it or sent garbage."""
    try:
        readable, _, _ = select.select([sock], [], [], 0)
    except (OSError, ValueError):
        return True
    return bool(readable)


class _Pool:
    """Idle connections are reused last in, first out. The lock is never held across I/O."""

    def __init__(self, factory: Callable[[], HTTPConnection]) -> None:
        self._factory = factory
        self._state = _PoolState()

    def _current(self) -> _PoolState:
        state = self._state
        if state.pid != os.getpid():
            # After a fork the inherited lock may be held for ever, and the inherited
            # sockets are the parent's: drop both, without taking or closing anything.
            state = _PoolState()
            self._state = state
        return state

    def take(self) -> _Lease:
        """A usable idle connection, or a new one that is not connected yet."""
        state = self._current()
        while True:
            with state.lock:
                connection = state.idle.pop() if state.idle else None
                generation = state.generation
            if connection is None:
                return _Lease(self._factory(), state, generation)
            if not _is_stale(connection.sock):
                return _Lease(connection, state, generation)
            connection.close()

    def give_back(self, lease: _Lease) -> None:
        """Keeps a reusable connection, unless ``close()`` ran meanwhile or the pool is full."""
        state = self._current()
        with state.lock:
            if (
                lease.state is state
                and lease.generation == state.generation
                and len(state.idle) < MAX_IDLE
            ):
                state.idle.append(lease.connection)
                return
        lease.connection.close()

    def close(self) -> None:
        """Closes the idle connections; those in use are closed when given back."""
        state = self._current()
        with state.lock:
            idle, state.idle = state.idle, []
            state.generation += 1
        for connection in idle:
            connection.close()
