"""Connection reuse, threads and fork."""

import contextlib
import os
import select
import signal
import threading
from concurrent.futures import ThreadPoolExecutor

import pytest

from pidgey_client import PidgeyClient, PidgeyError
from tests.support.fixtures import MESSAGE, SUCCESS, TOKEN
from tests.support.server import drop, respond


@pytest.fixture
def client(server):
    with PidgeyClient(token=TOKEN, base_url=server.base_url, timeout=5, max_retries=0) as made:
        yield made


def test_sequential_sends_reuse_one_connection(server, client):
    server.expect(respond(200, SUCCESS), respond(200, SUCCESS))

    client.send(**MESSAGE)
    client.send(**MESSAGE)

    assert server.connections == 1


@pytest.mark.parametrize(
    ("answer", "connections"),
    [
        (respond(200, SUCCESS, {"Connection": "close"}), 2),
        (respond(200, b"x" * (64 * 1024 + 1)), 2),
        (drop(), 2),
        # An error answer read in full leaves the connection usable.
        (respond(500), 1),
    ],
    ids=["connection close", "over the cap", "error", "read error answer"],
)
def test_what_drops_the_connection(server, client, answer, connections):
    server.expect(answer, respond(200, SUCCESS))
    with contextlib.suppress(PidgeyError):
        client.send(**MESSAGE)

    client.send(**MESSAGE)

    assert server.connections == connections


def test_threads_share_one_client(server, client):
    together = threading.Barrier(20)

    def answer(handler):
        together.wait(5)
        respond(200, SUCCESS)(handler)

    server.expect(*[answer] * 20)

    with ThreadPoolExecutor(20) as threads:
        results = list(threads.map(lambda _: client.send(**MESSAGE), range(20)))

    assert [result["status"] for result in results] == ["sent"] * 20
    assert server.connections == 20
    assert len(client._pool._state.idle) == 10


def test_close_while_another_thread_sends(server, client):
    received, release = threading.Event(), threading.Event()

    def answer(handler):
        received.set()
        release.wait(5)
        respond(200, SUCCESS)(handler)

    server.expect(answer)

    with ThreadPoolExecutor(1) as threads:
        sending = threads.submit(client.send, **MESSAGE)
        assert received.wait(5)
        client.close()
        release.set()
        assert sending.result()["status"] == "sent"

    assert client._pool._state.idle == []


@pytest.mark.skipif(not hasattr(os, "fork"), reason="POSIX only")
@pytest.mark.filterwarnings("ignore:.*fork:DeprecationWarning")
def test_fork_while_another_thread_holds_the_pool_lock(server, client):
    server.expect(respond(200, SUCCESS), respond(200, SUCCESS), respond(200, SUCCESS))
    client.send(**MESSAGE)
    held, release = threading.Event(), threading.Event()

    def hold():
        with client._pool._state.lock:
            held.set()
            release.wait(5)

    holder = threading.Thread(target=hold)
    holder.start()
    assert held.wait(5)
    reader, writer = os.pipe()

    child = os.fork()
    if child == 0:  # pragma: no cover - the child leaves no coverage data
        outcome = b"failed"
        try:
            outcome = client.send(**MESSAGE)["status"].encode()
        finally:
            os.write(writer, outcome)
            os._exit(0)

    release.set()
    holder.join()
    ready = select.select([reader], [], [], 5)[0]
    if not ready:  # pragma: no cover - only when the child deadlocks
        os.kill(child, signal.SIGKILL)
    os.waitpid(child, 0)
    outcome = os.read(reader, 100) if ready else b"deadlock"
    os.close(reader)
    os.close(writer)

    assert outcome == b"sent"
    assert server.connections == 2
    client.send(**MESSAGE)  # the parent's connection is untouched
    assert server.connections == 2
