import http.client
import socket
import ssl
import time
from functools import partial

import pytest

from pidgey_client._pool import _Pool
from pidgey_client._secret import _Secret
from pidgey_client._transport import (
    CONNECT,
    MAX_RESPONSE_BYTES,
    REQUEST,
    _Failure,
    _Request,
    _Response,
    attempt,
)
from tests.support.fixtures import TOKEN
from tests.support.server import chunked, drip, drop, idle_close, raw, respond, stall

OK = b"HTTP/1.1 200 OK\r\n"


class Transport:
    """Attempts against one server, sharing a pool."""

    def __init__(self, port: int, context: ssl.SSLContext | None = None):
        self.context = context
        cls = http.client.HTTPConnection if context is None else http.client.HTTPSConnection
        self.pool = _Pool(partial(cls, "127.0.0.1", port))

    def __call__(self, timeout: float = 2.0) -> _Response | _Failure:
        request = _Request("/v1/messages", b"{}", "key-1")
        deadline = time.monotonic() + timeout
        return attempt(self.pool, self.context, _Secret(TOKEN), request, deadline)


@pytest.fixture
def transport(server):
    return Transport(server.server_address[1])


def body_of(outcome) -> bytes:
    assert isinstance(outcome, _Response), outcome
    return outcome.body


def failure(outcome, phase, kind) -> None:
    assert isinstance(outcome, _Failure)
    assert outcome.phase == phase
    assert isinstance(outcome.error, kind)


def test_response_and_reuse(server, transport):
    server.expect(respond(200, b"one"), respond(201, b""), chunked(200, b"thr", b"ee"))

    bodies = [body_of(transport()) for _ in range(3)]

    assert bodies == [b"one", b"", b"three"]
    assert server.connections == 1


def test_refused_port(refused_port):
    failure(Transport(refused_port)(), CONNECT, ConnectionRefusedError)


def test_deadline_already_over(server, transport):
    failure(transport(timeout=0), CONNECT, TimeoutError)
    assert server.requests == []


def test_each_address_is_tried(server, transport, refused_port, monkeypatch):
    real = socket.getaddrinfo
    port = server.server_address[1]

    def both(host, asked, *args, **kwargs):
        return real(host, refused_port, *args, **kwargs) + real(host, port, *args, **kwargs)

    monkeypatch.setattr(socket, "getaddrinfo", both)
    server.expect(respond(200))

    assert isinstance(transport(), _Response)


def test_a_host_without_address(transport, monkeypatch):
    monkeypatch.setattr(socket, "getaddrinfo", lambda *args, **kwargs: [])

    failure(transport(), CONNECT, OSError)


def test_a_socket_that_cannot_be_made(transport, monkeypatch):
    def unsupported(*args, **kwargs):
        raise OSError("address family not supported")

    addresses = socket.getaddrinfo("127.0.0.1", 1, type=socket.SOCK_STREAM)
    monkeypatch.setattr(socket, "getaddrinfo", lambda *args, **kwargs: addresses)
    monkeypatch.setattr(socket, "socket", unsupported)

    failure(transport(), CONNECT, OSError)


def test_untrusted_certificate(tls_server):
    outcome = Transport(tls_server.server_address[1], ssl.create_default_context())()

    failure(outcome, CONNECT, ssl.SSLCertVerificationError)
    assert tls_server.requests == []


@pytest.mark.parametrize(
    ("behaviour", "kind"),
    [
        (drop(), http.client.RemoteDisconnected),
        (stall(), TimeoutError),
        (raw(b"nonsense\r\n\r\n"), http.client.BadStatusLine),
        (raw(OK + b"a: b\r\n" * 101 + b"\r\n"), http.client.HTTPException),
        (raw(OK + b"a: " + b"b" * 70000 + b"\r\n\r\n"), http.client.LineTooLong),
        (raw(OK + b"Content-Length: 9\r\n\r\nshort"), http.client.IncompleteRead),
        (raw(OK + b"Transfer-Encoding: chunked\r\n\r\n9\r\nshort"), http.client.IncompleteRead),
    ],
    ids=["drop", "stall", "status line", "headers", "long line", "short body", "short chunk"],
)
def test_failures_after_the_request_is_written(server, transport, behaviour, kind):
    server.expect(behaviour, respond(200))

    failure(transport(timeout=0.3), REQUEST, kind)
    assert isinstance(transport(), _Response)
    assert server.connections == 2


@pytest.mark.parametrize(
    "behaviour",
    [
        drip(OK + b"Content-Length: 500\r\n\r\n", b"x" * 500),
        drip(OK + b"Connection: close\r\n\r\n", b"x" * 500),
        drip(OK, b"a: b\r\n" * 80),
        drip(OK + b"Transfer-Encoding: chunked\r\n\r\n", b"0" * 500),
    ],
    ids=["body", "close-delimited body", "headers", "chunk size"],
)
def test_the_deadline_holds_against_a_drip(server, transport, behaviour):
    server.expect(behaviour)
    started = time.monotonic()

    outcome = transport(timeout=0.3)

    failure(outcome, REQUEST, TimeoutError)
    assert time.monotonic() - started < 3


@pytest.mark.parametrize(
    "behaviour",
    [
        raw(OK + b"Content-Length: %d\r\n\r\n" % (MAX_RESPONSE_BYTES + 1)),
        chunked(200, b"x" * MAX_RESPONSE_BYTES, b"x"),
        raw(OK + b"\r\n" + b"x" * (MAX_RESPONSE_BYTES + 1)),
    ],
    ids=["content length", "chunked", "close delimited"],
)
def test_over_the_cap(server, transport, behaviour):
    server.expect(behaviour, respond(200))

    outcome = transport()

    assert isinstance(outcome, _Response)
    assert (outcome.over_cap, outcome.body) == (True, b"")
    assert isinstance(transport(), _Response)
    assert server.connections == 2


def test_a_body_of_exactly_the_cap(server, transport):
    server.expect(respond(200, b"x" * MAX_RESPONSE_BYTES))

    outcome = transport()

    assert isinstance(outcome, _Response)
    assert (outcome.over_cap, len(outcome.body)) == (False, MAX_RESPONSE_BYTES)


def test_connection_close_drops_the_connection(server, transport):
    server.expect(respond(200, b"a", {"Connection": "close"}), respond(200, b"b"))

    assert [body_of(transport()), body_of(transport())] == [b"a", b"b"]
    assert server.connections == 2


def test_an_idle_close_is_noticed_before_reuse(server, transport):
    server.expect(idle_close(respond(200, b"a")), respond(200, b"b"))
    first = body_of(transport())
    assert server.closed_idle.wait(2)

    second = body_of(transport())

    assert [first, second] == [b"a", b"b"]
    assert server.connections == 2


def test_interrupts_propagate_and_drop_the_connection(server, transport, monkeypatch):
    def interrupt(*args, **kwargs):
        raise KeyboardInterrupt

    monkeypatch.setattr(http.client.HTTPConnection, "getresponse", interrupt)
    server.expect(respond(200))

    with pytest.raises(KeyboardInterrupt):
        transport()

    assert transport.pool._state.idle == []
