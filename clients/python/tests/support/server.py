"""A scripted HTTP(S) server on 127.0.0.1: real HTTP, never mocked."""

import contextlib
import json
import socket
import ssl
import threading
from collections import deque
from collections.abc import Callable
from dataclasses import dataclass
from email.message import Message
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from typing import Any


@dataclass
class Recorded:
    method: str
    path: str
    headers: Message
    body: bytes


Behaviour = Callable[["Handler"], None]


class ScriptedServer(ThreadingHTTPServer):
    daemon_threads = True
    request_queue_size = 64

    def __init__(self, context: ssl.SSLContext | None = None) -> None:
        super().__init__(("127.0.0.1", 0), Handler)
        self.context = context
        self.script: deque[Behaviour] = deque()
        self.requests: list[Recorded] = []
        self.connections = 0
        self.unscripted = 0
        self.sockets: list[socket.socket] = []
        self.stopping = threading.Event()
        self.closed_idle = threading.Event()
        self.thread = threading.Thread(target=self.serve_forever, args=(0.01,), daemon=True)
        self.thread.start()

    @property
    def base_url(self) -> str:
        scheme = "http" if self.context is None else "https"
        return f"{scheme}://127.0.0.1:{self.server_address[1]}"

    def expect(self, *behaviours: Behaviour) -> None:
        """Queues one behaviour per expected request."""
        self.script.extend(behaviours)

    def get_request(self) -> tuple[socket.socket, Any]:
        sock, address = super().get_request()
        self.connections += 1
        if self.context is not None:
            sock = self.context.wrap_socket(sock, server_side=True, do_handshake_on_connect=False)
        self.sockets.append(sock)
        return sock, address

    def handle_error(self, request: object, client_address: object) -> None:
        """A client that gave up on a connection is expected."""

    def stop(self) -> None:
        self.stopping.set()
        for sock in self.sockets:
            with contextlib.suppress(OSError):  # already closed
                sock.shutdown(socket.SHUT_RDWR)
            sock.close()
        self.shutdown()
        self.server_close()


class Handler(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"
    server: ScriptedServer

    def do_POST(self) -> None:
        body = self.rfile.read(int(self.headers.get("Content-Length", "0")))
        self.server.requests.append(Recorded(self.command, self.path, self.headers, body))
        if self.server.script:
            self.server.script.popleft()(self)
        else:
            self.server.unscripted += 1
            respond(500, b"unscripted request")(self)

    def log_message(self, format: str, *args: object) -> None:
        """Silent."""

    def head(self, status: int, headers: dict[str, str]) -> None:
        self.send_response_only(status)
        for name, value in headers.items():
            self.send_header(name, value)
        self.end_headers()


def respond(
    status: int = 200,
    body: bytes | str | dict[str, Any] = b"",
    headers: dict[str, str] | None = None,
) -> Behaviour:
    """A whole answer; ``Connection: close`` in ``headers`` closes the connection."""
    if isinstance(body, dict):
        body = json.dumps(body)
    data = body.encode("utf-8") if isinstance(body, str) else body

    def behaviour(handler: Handler) -> None:
        handler.head(status, {"Content-Length": str(len(data)), **(headers or {})})
        handler.wfile.write(data)

    return behaviour


def echo_token(build: Callable[[str], tuple[int, str]]) -> Behaviour:
    """Answers what ``build`` makes of the token of the request."""

    def behaviour(handler: Handler) -> None:
        token = handler.headers["Authorization"].removeprefix("Bearer ")
        status, body = build(token)
        respond(status, body)(handler)

    return behaviour


def raw(data: bytes) -> Behaviour:
    """Writes ``data`` as is, then closes the connection."""

    def behaviour(handler: Handler) -> None:
        handler.wfile.write(data)
        handler.close_connection = True

    return behaviour


def chunked(status: int, *chunks: bytes) -> Behaviour:
    def behaviour(handler: Handler) -> None:
        handler.head(status, {"Transfer-Encoding": "chunked"})
        for chunk in chunks:
            handler.wfile.write(b"%x\r\n%s\r\n" % (len(chunk), chunk))
        handler.wfile.write(b"0\r\n\r\n")

    return behaviour


def drop() -> Behaviour:
    """Closes the connection after reading the request, without an answer."""
    return raw(b"")


def stall(seconds: float = 5.0) -> Behaviour:
    """Answers nothing for ``seconds``, or until the server stops."""

    def behaviour(handler: Handler) -> None:
        handler.server.stopping.wait(seconds)
        handler.close_connection = True

    return behaviour


def drip(first: bytes, rest: bytes, pause: float = 0.05) -> Behaviour:
    """Writes ``first`` at once, then ``rest`` one byte at a time."""

    def behaviour(handler: Handler) -> None:
        handler.wfile.write(first)
        for index in range(len(rest)):
            if handler.server.stopping.wait(pause):
                break
            handler.wfile.write(rest[index : index + 1])
        handler.close_connection = True

    return behaviour


def idle_close(behaviour: Behaviour) -> Behaviour:
    """Answers, keeping the connection alive, then closes it while it is idle."""

    def closing(handler: Handler) -> None:
        behaviour(handler)
        handler.wfile.flush()
        handler.connection.shutdown(socket.SHUT_RDWR)
        handler.close_connection = True
        handler.server.closed_idle.set()

    return closing
