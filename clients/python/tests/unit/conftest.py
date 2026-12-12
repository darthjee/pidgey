"""Fixtures of the unit tests."""

import socket
import ssl
from collections.abc import Iterator
from pathlib import Path

import pytest
import trustme

from tests.support.server import ScriptedServer


def _serve(context: ssl.SSLContext | None) -> Iterator[ScriptedServer]:
    server = ScriptedServer(context)
    try:
        yield server
    finally:
        server.stop()
    assert server.unscripted == 0, "the server received a request beyond its script"


@pytest.fixture
def server() -> Iterator[ScriptedServer]:
    yield from _serve(None)


@pytest.fixture
def ca_file(tmp_path: Path) -> Path:
    return tmp_path / "ca.pem"


@pytest.fixture
def tls_server(ca_file: Path) -> Iterator[ScriptedServer]:
    """A server with a certificate of a test CA, whose PEM is written to ``ca_file``."""
    ca = trustme.CA()
    ca.cert_pem.write_to_path(str(ca_file))
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    ca.issue_cert("127.0.0.1").configure_cert(context)
    yield from _serve(context)


@pytest.fixture
def refused_port() -> int:
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        return int(sock.getsockname()[1])
