import os
import select
import socket
from http.client import HTTPConnection

import pytest

from pidgey_client._pool import MAX_IDLE, _Pool


@pytest.fixture
def connections():
    """Connections over socket pairs, so that the stale probe has real sockets."""
    peers: list[socket.socket] = []
    made: list[HTTPConnection] = []

    def factory() -> HTTPConnection:
        connection = HTTPConnection("127.0.0.1", 1)
        connection.sock, peer = socket.socketpair()
        peers.append(peer)
        made.append(connection)
        return connection

    yield factory, peers
    for connection in made:
        connection.close()
    for peer in peers:
        peer.close()


def test_idle_connections_are_reused_last_in_first_out(connections):
    pool = _Pool(connections[0])
    first, second = pool.take(), pool.take()
    pool.give_back(first)
    pool.give_back(second)

    assert pool.take().connection is second.connection
    assert pool.take().connection is first.connection


def test_at_most_ten_idle_connections(connections):
    pool = _Pool(connections[0])
    leases = [pool.take() for _ in range(MAX_IDLE + 2)]
    for lease in leases:
        pool.give_back(lease)

    assert len(pool._state.idle) == MAX_IDLE
    assert [lease.connection.sock for lease in leases[MAX_IDLE:]] == [None, None]


def test_close_closes_idle_connections_and_those_given_back_later(connections):
    pool = _Pool(connections[0])
    idle, in_use = pool.take(), pool.take()
    pool.give_back(idle)

    pool.close()
    pool.give_back(in_use)

    assert idle.connection.sock is None
    assert in_use.connection.sock is None
    assert pool._state.idle == []
    pool.give_back(pool.take())
    assert len(pool._state.idle) == 1


def test_a_readable_idle_connection_is_discarded(connections):
    factory, peers = connections
    pool = _Pool(factory)
    stale = pool.take()
    pool.give_back(stale)
    peers[0].close()

    assert pool.take().connection is not stale.connection
    assert stale.connection.sock is None


def test_a_connection_that_cannot_be_probed_is_discarded(connections, monkeypatch):
    pool = _Pool(connections[0])
    lease = pool.take()
    pool.give_back(lease)

    def out_of_range(*args):
        raise ValueError("filedescriptor out of range in select()")

    monkeypatch.setattr(select, "select", out_of_range)

    assert pool.take().connection is not lease.connection


def test_another_process_gets_a_new_state_without_touching_the_old_one(connections):
    pool = _Pool(connections[0])
    idle, in_use = pool.take(), pool.take()
    pool.give_back(idle)
    inherited = pool._state
    inherited.pid = os.getpid() + 1
    inherited.lock.acquire()  # as if held by a thread that did not survive the fork

    fresh = pool.take()
    pool.give_back(in_use)

    assert pool._state is not inherited
    assert fresh.connection is not idle.connection
    assert idle.connection.sock is not None  # dropped, not closed
    assert inherited.idle == [idle.connection]
