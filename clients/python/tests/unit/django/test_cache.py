"""The cache of the shared clients: its bound, two adds of one key, and a fork."""

import hmac
import os
import signal
import threading
from http.client import HTTPConnection

import pytest
from django.conf import settings
from django.core.mail import send_mail
from django.test import override_settings

from pidgey_client import PidgeyClient
from pidgey_client._secret import _Secret
from pidgey_client.django import EmailBackend
from pidgey_client.django._cache import _CACHE, _SALT, token_digest
from tests.support.fixtures import MESSAGE, SUCCESS, TOKEN
from tests.support.server import ScriptedServer, respond

KEY: tuple[object, ...] = ("key",)


def new_client() -> PidgeyClient:
    return PidgeyClient(token=TOKEN, base_url="https://pidgey.example.com")


def connect(server: ScriptedServer, client: PidgeyClient) -> HTTPConnection:
    """Sends once, and returns the connection the client keeps."""
    server.expect(respond(200, SUCCESS))
    client.send(**MESSAGE)
    return client._pool._state.idle[-1]


def test_a_ninth_client_closes_the_least_recently_used_one(server):
    with override_settings(PIDGEY_BASE_URL=server.base_url, PIDGEY_TOKEN=TOKEN):
        clients = [EmailBackend(timeout=seconds)._client for seconds in range(1, 9)]
        used_again, oldest = connect(server, clients[0]), connect(server, clients[1])
        assert EmailBackend(timeout=1)._client is clients[0]

        EmailBackend(timeout=9)

        assert oldest.sock is None
        assert used_again.sock is not None
        assert len(_CACHE._state.entries) == 8
        assert EmailBackend(timeout=1)._client is clients[0]
        assert EmailBackend(timeout=2)._client is not clients[1]


def test_a_second_client_of_a_key_is_closed_and_the_first_kept(server):
    first, second = (PidgeyClient(token=TOKEN, base_url=server.base_url) for _ in range(2))
    kept, redundant = connect(server, first), connect(server, second)

    assert _CACHE.add(KEY, first) is first
    assert _CACHE.add(KEY, second) is first

    assert redundant.sock is None
    assert kept.sock is not None
    assert _CACHE.get(KEY) is first


@pytest.mark.parametrize("keys", [range(9), [0, 0]], ids=["evicted", "redundant"])
def test_a_client_is_closed_after_the_lock_is_released(monkeypatch, keys):
    locked: list[bool] = []
    clients = [new_client() for _ in keys]
    for client in clients:
        monkeypatch.setattr(client, "close", lambda: locked.append(_CACHE._state.lock.locked()))

    for key, client in zip(keys, clients, strict=True):
        _CACHE.add((key,), client)

    assert locked == [False]


def test_an_unhashable_key_is_a_miss():
    assert _CACHE.get(([30],)) is None


def digest(token: object) -> bytes:
    return token_digest(_Secret(token))


def test_the_digest_is_keyed_and_never_raises():
    assert digest(TOKEN) == hmac.new(_SALT, TOKEN.encode(), "sha256").digest()
    assert digest(TOKEN) != digest(f"{TOKEN}0")
    assert digest(f" {TOKEN}\n") == digest(TOKEN)  # the client strips it too
    assert digest(8) == hmac.new(_SALT, b"", "sha256").digest()  # held as ""
    assert len(digest("\udcff")) == 32


def test_a_token_changed_during_the_lookup_is_not_cached_under_the_old_one(server, monkeypatch):
    lookup = _CACHE.get

    def change_then_look_up(key: tuple[object, ...]) -> PidgeyClient | None:
        settings.PIDGEY_TOKEN = "pdg_example9876543210"
        return lookup(key)

    server.expect(respond(200, SUCCESS))
    with override_settings(PIDGEY_BASE_URL=server.base_url, PIDGEY_TOKEN=TOKEN):
        with monkeypatch.context() as patch:
            patch.setattr(_CACHE, "get", change_then_look_up)
            client = EmailBackend()._client

        client.send(**MESSAGE)
        settings.PIDGEY_TOKEN = TOKEN
        assert EmailBackend()._client is client

    assert server.requests[0].headers["Authorization"] == f"Bearer {TOKEN}"
    assert [key[-1] for key in _CACHE._state.entries] == [digest(TOKEN)]


def test_no_key_holds_the_token():
    with override_settings(PIDGEY_BASE_URL="https://pidgey.example.com", PIDGEY_TOKEN=TOKEN):
        EmailBackend()

    assert len(_CACHE._state.entries) == 1
    assert TOKEN not in repr(list(_CACHE._state.entries))


def test_another_process_gets_a_new_state_without_touching_the_old_one(server):
    client = PidgeyClient(token=TOKEN, base_url=server.base_url)
    connection = connect(server, client)
    _CACHE.add(KEY, client)
    inherited = _CACHE._state
    inherited.pid = os.getpid() + 1
    inherited.lock.acquire()  # as if held by a thread that did not survive the fork

    assert _CACHE.get(KEY) is None

    assert _CACHE._state is not inherited
    assert connection.sock is not None  # dropped, not closed
    assert list(inherited.entries.values()) == [client]
    client.close()


def send_mail_and_exit() -> None:
    """The child: exits with 0 once its email reached a server of its own.

    The server is the child's, so that the parent forks with no thread of its own running.
    """
    status = 1
    try:
        # The handler is the one of pytest-timeout: a deadlocked child is killed instead.
        signal.signal(signal.SIGALRM, signal.SIG_DFL)
        signal.alarm(5)
        server = ScriptedServer()
        server.expect(respond(200, SUCCESS))
        with override_settings(PIDGEY_BASE_URL=server.base_url, PIDGEY_TOKEN=TOKEN):
            sent = send_mail("Hello", "Hi!", None, ["ann@example.com"])
        if sent == 1 and len(server.requests) == 1:
            status = 0
    finally:
        os._exit(status)


@pytest.mark.skipif(os.name != "posix", reason="os.fork exists on POSIX only")
def test_a_child_forked_while_the_lock_is_held_sends_mail():
    inherited = _CACHE._state
    holder = threading.Thread(target=inherited.lock.acquire)
    holder.start()
    holder.join()  # the lock stays held, by no thread

    pid = os.fork()
    if pid == 0:
        send_mail_and_exit()
    _, status = os.waitpid(pid, 0)

    assert os.waitstatus_to_exitcode(status) == 0
    assert inherited.lock.locked()
