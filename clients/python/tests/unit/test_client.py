import json
import ssl
import time
import uuid

import pytest

from pidgey_client import PidgeyClient, PidgeyError, __version__, _client
from tests.support.fixtures import ERROR_CASES, MESSAGE, SUCCESS, TOKEN, envelope
from tests.support.server import drop, raw, respond, stall
from tests.support.user_agent import assert_recognized_user_agent

OK = b"HTTP/1.1 200 OK\r\n"


@pytest.fixture
def client(server):
    """One attempt per ``send``: the retries have their own tests."""
    with PidgeyClient(token=TOKEN, base_url=server.base_url, timeout=2, max_retries=0) as made:
        yield made


def failure(client, **message) -> PidgeyError:
    with pytest.raises(PidgeyError) as caught:
        client.send(**{**MESSAGE, **message})
    return caught.value


def test_success(server, client):
    server.expect(respond(200, {**SUCCESS, "added_later": 1}))

    result = client.send(**MESSAGE)

    assert result == {**SUCCESS, "added_later": 1, "replayed": False}


def test_replayed(server, client):
    server.expect(respond(200, SUCCESS, {"Idempotent-Replayed": "true"}))

    assert client.send(**MESSAGE)["replayed"] is True


def test_request(server, client):
    server.expect(respond(200, SUCCESS), respond(200, SUCCESS))

    client.send(**MESSAGE)
    client.send(**MESSAGE)

    first, second = server.requests
    key = first.headers["Idempotency-Key"]
    assert (first.method, first.path) == ("POST", "/v1/messages")
    assert dict(first.headers) == {
        "Host": server.base_url.removeprefix("http://"),
        "Authorization": f"Bearer {TOKEN}",
        "Content-Type": "application/json",
        "Accept": "application/json",
        "Accept-Encoding": "identity",
        "User-Agent": f"pidgey-client-python/{__version__}",
        "Idempotency-Key": key,
        "Content-Length": str(len(first.body)),
    }
    assert str(uuid.UUID(key)) == key
    assert second.headers["Idempotency-Key"] != key
    assert json.loads(first.body) == MESSAGE


def test_the_server_recognizes_the_user_agent(server, client):
    server.expect(respond(200, SUCCESS))

    client.send(**MESSAGE)

    assert_recognized_user_agent(server.requests[0].headers["User-Agent"])


@pytest.mark.parametrize("integration", ["billing", "", " Billing "], ids=["slug", "empty", "raw"])
def test_integration_is_sent_as_given(server, client, integration):
    server.expect(respond(200, SUCCESS))

    client.send(**MESSAGE, integration=integration)

    assert json.loads(server.requests[0].body) == {**MESSAGE, "integration": integration}


@pytest.mark.parametrize("arguments", [{}, {"integration": None}], ids=["absent", "None"])
def test_without_integration_the_body_is_unchanged(server, client, arguments):
    server.expect(respond(200, SUCCESS))

    client.send(**MESSAGE, **arguments)

    assert server.requests[0].body == (
        b'{"to": "user@example.com", "subject": "Hello", "text": "Hi!"}'
    )


def test_path_prefix_and_caller_key(server):
    client = PidgeyClient(token=f" {TOKEN}\n", base_url=f"{server.base_url}/pidgey/")
    server.expect(respond(200, SUCCESS))

    client.send(**MESSAGE, idempotency_key="order-1234")

    request = server.requests[0]
    assert request.path == "/pidgey/v1/messages"
    assert request.headers["Idempotency-Key"] == "order-1234"
    assert request.headers["Authorization"] == f"Bearer {TOKEN}"


def test_non_ascii_body_is_utf8(server, client):
    server.expect(respond(200, SUCCESS))

    client.send(to="user@example.com", subject="Olá", html="<p>日本</p>")

    assert server.requests[0].body == (
        '{"to": "user@example.com", "subject": "Olá", "html": "<p>日本</p>"}'.encode()
    )


@pytest.mark.parametrize(
    "arguments",
    [
        {"subject": "a\ud800"},
        {"to": 1},
        {"text": b"Hi"},
        {"integration": 1},
        {"integration": b"billing"},
        {"idempotency_key": ""},
        {"idempotency_key": "a b"},
        {"idempotency_key": "k" * 256},
        {"idempotency_key": 1},
    ],
    ids=[
        "surrogate",
        "int",
        "bytes",
        "int integration",
        "bytes integration",
        "empty key",
        "space in key",
        "long key",
        "int key",
    ],
)
def test_bad_arguments_send_nothing(server, client, arguments):
    error = failure(client, **arguments)

    assert (error.code, error.possibly_sent) == ("CLIENT_CONFIGURATION", False)
    assert (error.__cause__, error.__context__) == (None, None)
    assert server.requests == []


def test_unknown_field_is_a_type_error(client):
    with pytest.raises(TypeError):
        client.send(**MESSAGE, cc="other@example.com")


@pytest.mark.parametrize(("status", "code", "possibly_sent"), ERROR_CASES)
def test_envelope(server, client, status, code, possibly_sent):
    body = envelope(status, code, "boom")
    server.expect(respond(status, body))

    error = failure(client)

    assert (error.status_code, error.code, error.message) == (status, code, "boom")
    assert error.possibly_sent is possibly_sent
    assert (error.details, error.smtp, error.__cause__) == (None, None, None)
    assert (json.loads(error.body or ""), error.body_truncated) == (body, False)


def test_envelope_details_smtp_and_status(server, client):
    smtp = {"code": 550, "message": "no such user"}
    body = envelope(499, "VALIDATION_FAILED", "boom", details=["a"], smtp=smtp)
    server.expect(respond(400, body), respond(400, {**body, "statusCode": "400"}))

    error = failure(client)

    assert (error.status_code, error.details, error.smtp) == (499, ["a"], smtp)
    assert failure(client).status_code == 400


@pytest.mark.parametrize(
    ("status", "body", "possibly_sent"),
    [
        (500, "<html>", True),
        (599, "[]", True),
        (502, '{"error": "bad gateway"}', True),
        (404, '{"error": {"code": 1, "message": "a"}}', False),
        (400, '{"error": {"code": "A"}}', False),
        (101, "", False),
        (600, "", False),
        (301, '{"error": {"code": "A", "message": "a"}}', False),
        (302, "moved", False),
        (200, "", True),
        (200, "[1]", True),
        (201, '"sent"', True),
        (200, "[" * 60000, True),
    ],
    ids=[
        "html 500",
        "array 599",
        "string error",
        "int code",
        "no message",
        "101",
        "600",
        "301 envelope",
        "302",
        "empty 200",
        "array 200",
        "string 201",
        "deeply nested",
    ],
)
def test_invalid_responses(server, client, status, body, possibly_sent):
    server.expect(respond(status, body, {"Location": "https://pidgey.example.com"}))

    error = failure(client)

    assert (error.code, error.status_code) == ("INVALID_RESPONSE", status)
    assert error.possibly_sent is possibly_sent
    assert len(server.requests) == 1


def test_a_byte_order_mark_is_ignored(server, client):
    server.expect(respond(200, "﻿" + json.dumps(SUCCESS)))

    assert client.send(**MESSAGE)["status"] == "sent"


def test_content_encoding_is_not_decompressed(server, client):
    server.expect(respond(200, b"\x1f\x8b\x08\x00garbage", {"Content-Encoding": "gzip"}))

    assert failure(client).code == "INVALID_RESPONSE"


@pytest.mark.parametrize(
    ("status", "possibly_sent"), [(200, True), (500, True), (400, False), (302, False)]
)
def test_over_the_cap(server, client, status, possibly_sent):
    server.expect(respond(status, b"x" * (64 * 1024 + 1)))

    error = failure(client)

    assert (error.code, error.status_code) == ("INVALID_RESPONSE", status)
    assert error.possibly_sent is possibly_sent
    assert (error.body, error.body_truncated) == (None, False)


def test_body_is_cut_without_splitting_a_character(server, client):
    server.expect(respond(500, "a" + "é" * 4000))

    error = failure(client)

    assert error.body == "a" + "é" * 2047
    assert error.body_truncated is True


def test_connect_failure(refused_port):
    url = f"http://127.0.0.1:{refused_port}"
    client = PidgeyClient(token=TOKEN, base_url=url, max_retries=0)

    error = failure(client)

    assert (error.code, error.possibly_sent, error.status_code) == ("NETWORK_ERROR", False, None)
    assert isinstance(error.__cause__, ConnectionRefusedError)


@pytest.mark.parametrize(
    ("behaviour", "code"),
    [
        (drop(), "NETWORK_ERROR"),
        (stall(), "NETWORK_ERROR"),
        (raw(b"nonsense\r\n\r\n"), "NETWORK_ERROR"),
        (raw(OK + b"a: b\r\n" * 101 + b"\r\n"), "INVALID_RESPONSE"),
        (raw(OK + b"a: " + b"b" * 70000 + b"\r\n\r\n"), "INVALID_RESPONSE"),
    ],
    ids=["drop", "stall", "status line", "too many headers", "long line"],
)
def test_failures_after_the_request_is_written(server, behaviour, code):
    client = PidgeyClient(token=TOKEN, base_url=server.base_url, timeout=0.3, max_retries=0)
    server.expect(behaviour)

    error = failure(client)

    assert (error.code, error.possibly_sent, error.status_code) == (code, True, None)
    assert error.__cause__ is not None


def test_total_timeout_cuts_the_attempt(server):
    client = PidgeyClient(token=TOKEN, base_url=server.base_url, total_timeout=0.3, max_retries=0)
    server.expect(stall())
    started = time.monotonic()

    error = failure(client)

    assert (error.code, error.possibly_sent) == ("NETWORK_ERROR", True)
    assert time.monotonic() - started < 3


def test_tls_with_a_private_ca(tls_server, ca_file, monkeypatch):
    error = failure(PidgeyClient(token=TOKEN, base_url=tls_server.base_url, max_retries=0))
    assert (error.code, error.possibly_sent) == ("NETWORK_ERROR", False)
    assert isinstance(error.__cause__, ssl.SSLCertVerificationError)

    monkeypatch.setenv("SSL_CERT_FILE", str(ca_file))
    tls_server.expect(respond(200, SUCCESS), respond(200, SUCCESS))
    with PidgeyClient(token=TOKEN, base_url=tls_server.base_url) as client:
        assert client.send(**MESSAGE)["status"] == "sent"
        assert client.send(**MESSAGE)["status"] == "sent"
    assert tls_server.connections == 2  # the untrusted one, then one for both sends


def test_proxies_are_ignored(server, client, refused_port, monkeypatch):
    for name in ("HTTP_PROXY", "http_proxy", "HTTPS_PROXY", "https_proxy"):
        monkeypatch.setenv(name, f"http://127.0.0.1:{refused_port}")
    server.expect(respond(200, SUCCESS))

    assert client.send(**MESSAGE)["status"] == "sent"


def test_close_then_send(server, client):
    server.expect(respond(200, SUCCESS), respond(200, SUCCESS))
    client.send(**MESSAGE)

    client.close()
    client.send(**MESSAGE)

    assert server.connections == 2


@pytest.mark.parametrize("interrupt", [KeyboardInterrupt, SystemExit])
def test_interrupts_propagate_unwrapped(client, monkeypatch, interrupt):
    def interrupted(*args):
        raise interrupt

    monkeypatch.setattr(_client, "attempt", interrupted)

    with pytest.raises(interrupt):
        client.send(**MESSAGE)


def test_send_inside_an_except_block_keeps_the_callers_traceback(refused_port):
    url = f"http://127.0.0.1:{refused_port}"
    client = PidgeyClient(token=TOKEN, base_url=url, max_retries=0)

    try:
        raise KeyError("mine")
    except KeyError as mine:
        failure(client)
        kept = mine.__traceback__

    assert kept is not None
