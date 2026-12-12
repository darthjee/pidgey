"""One HTTP attempt over ``http.client``, bounded by a single deadline.

Never raises ``PidgeyError`` and never builds a message: it returns the response
or the original exception with its phase, so the error is raised far from the
frames that see the ``Authorization`` header.
"""

from __future__ import annotations

import http.client
import io
import socket
import ssl
import time
from functools import partial
from typing import NamedTuple

from ._pool import _Pool
from ._secret import _Secret
from ._version import __version__

MAX_RESPONSE_BYTES = 64 * 1024

# Before anything is written: the message is certainly not sent.
CONNECT = "connect"
# From the first write on: the message may have been delivered.
REQUEST = "request"


class _Request(NamedTuple):
    path: str
    body: bytes
    idempotency_key: str


class _Response(NamedTuple):
    status: int
    headers: http.client.HTTPMessage
    body: bytes
    over_cap: bool


class _Failure(NamedTuple):
    phase: str
    error: Exception


def _remaining(deadline: float) -> float:
    left = deadline - time.monotonic()
    if left <= 0:
        raise TimeoutError("timed out")
    return left


class _DeadlineReader(io.RawIOBase):
    """Resets the socket timeout to the time remaining before every ``recv``.

    Without it a server dripping its headers or body, each pause shorter than
    the timeout, would stretch one attempt for ever.
    """

    def __init__(self, raw: io.RawIOBase, sock: socket.socket, deadline: float) -> None:
        super().__init__()
        self._raw = raw
        self._sock = sock
        self._deadline = deadline

    def readable(self) -> bool:
        return True

    def readinto(self, buffer: object) -> int | None:
        self._sock.settimeout(_remaining(self._deadline))
        return self._raw.readinto(buffer)  # type: ignore[arg-type]

    def close(self) -> None:
        self._raw.close()
        super().close()


class _DeadlineResponse(http.client.HTTPResponse):
    def __init__(
        self,
        sock: socket.socket,
        debuglevel: int = 0,
        method: str | None = None,
        url: str | None = None,
        *,
        deadline: float,
    ) -> None:
        super().__init__(sock, debuglevel, method, url)
        self.fp = io.BufferedReader(_DeadlineReader(self.fp.detach(), sock, deadline))


def _open_socket(host: str, port: int, deadline: float) -> socket.socket:
    """``socket.create_connection``, with each address given only the time remaining."""
    failure: OSError | None = None
    for family, kind, protocol, _, address in socket.getaddrinfo(
        host, port, type=socket.SOCK_STREAM
    ):
        sock = None
        try:
            sock = socket.socket(family, kind, protocol)
            sock.settimeout(_remaining(deadline))
            sock.connect(address)
            sock.setsockopt(socket.IPPROTO_TCP, socket.TCP_NODELAY, 1)
            return sock
        except OSError as error:
            failure = error
            if sock is not None:
                sock.close()
    raise failure or OSError("the host has no address")


def _connect(
    connection: http.client.HTTPConnection, context: ssl.SSLContext | None, deadline: float
) -> socket.socket:
    sock = _open_socket(connection.host, connection.port, deadline)
    if context is None:
        return sock
    try:
        sock.settimeout(_remaining(deadline))
        return context.wrap_socket(sock, server_hostname=connection.host)
    except BaseException:
        sock.close()
        raise


def _write(connection: http.client.HTTPConnection, secret: _Secret, request: _Request) -> None:
    connection.putrequest("POST", request.path, skip_accept_encoding=True)
    # Built inline: the header value is never bound to a name of this library.
    connection.putheader("Authorization", "Bearer " + secret.value())
    connection.putheader("Content-Type", "application/json")
    connection.putheader("Accept", "application/json")
    connection.putheader("Accept-Encoding", "identity")
    connection.putheader("User-Agent", f"pidgey-client-python/{__version__}")
    connection.putheader("Idempotency-Key", request.idempotency_key)
    connection.putheader("Content-Length", str(len(request.body)))
    connection.endheaders(request.body)


def _read(response: http.client.HTTPResponse) -> tuple[bytes, bool]:
    """The body and whether it is over the cap, in which case it is not kept."""
    if response.length is not None and response.length > MAX_RESPONSE_BYTES:
        return b"", True
    body = bytearray()
    while len(body) <= MAX_RESPONSE_BYTES:
        chunk = response.read1(MAX_RESPONSE_BYTES + 1 - len(body))
        if not chunk:
            break
        body += chunk
    if len(body) > MAX_RESPONSE_BYTES:
        return b"", True
    if response.length:
        # ``read1`` ends quietly when the server closes early.
        raise http.client.IncompleteRead(b"", response.length)
    return bytes(body), False


def attempt(
    pool: _Pool,
    context: ssl.SSLContext | None,
    secret: _Secret,
    request: _Request,
    deadline: float,
) -> _Response | _Failure:
    """Sends the request once and reads the answer.

    Only ``Exception`` is caught: ``KeyboardInterrupt`` and friends propagate.
    """
    phase = CONNECT
    lease = None
    response = None
    reusable = False
    try:
        lease = pool.take()
        connection = lease.connection
        # A global ``HTTPConnection.debuglevel`` would print the Authorization header.
        connection.set_debuglevel(0)
        if connection.sock is None:
            connection.sock = _connect(connection, context, deadline)
        connection.sock.settimeout(_remaining(deadline))
        phase = REQUEST
        connection.response_class = partial(  # type: ignore[assignment]
            _DeadlineResponse, deadline=deadline
        )
        _write(connection, secret, request)
        response = connection.getresponse()
        body, over_cap = _read(response)
        reusable = not over_cap and not response.will_close
        return _Response(response.status, response.headers, body, over_cap)
    except Exception as error:
        return _Failure(phase, error)
    finally:
        if response is not None:
            response.close()
        if lease is not None:
            if reusable:
                pool.give_back(lease)
            else:
                lease.connection.close()
