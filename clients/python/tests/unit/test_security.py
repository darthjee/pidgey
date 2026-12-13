"""The token never shows: not in text, copies, frames or echoed responses."""

import copy
import http.client
import json
import pickle
import re
from typing import Any
from urllib.parse import quote

import pytest

from pidgey_client import PidgeyClient, PidgeyError
from tests.support.fixtures import ERROR_CASES, MESSAGE, SUCCESS, envelope
from tests.support.server import drop, echo_token, raw, respond, stall

# Holds '"', '\', '/', '+' and '%', so that every redacted form differs.
AWKWARD = 'pdg_example"a\\b/c+d%e0123456789'


def make(url: str, **options: Any) -> PidgeyClient:
    """A client of one attempt per ``send``, unless ``options`` says otherwise."""
    return PidgeyClient(token=AWKWARD, base_url=url, **{"max_retries": 0, **options})


def failure(client: PidgeyClient) -> PidgeyError:
    with pytest.raises(PidgeyError) as caught:
        client.send(**MESSAGE)
    return caught.value


def chain(error: BaseException) -> list[BaseException]:
    """The exception and everything it links to."""
    seen: list[BaseException] = []
    pending: list[BaseException | None] = [error]
    while pending:
        current = pending.pop()
        if current is not None and current not in seen:
            seen.append(current)
            pending += [current.__cause__, current.__context__]
    return seen


def holds_token(value: object) -> bool:
    if isinstance(value, str):
        return AWKWARD in value
    if isinstance(value, bytes):
        return AWKWARD.encode() in value
    if isinstance(value, dict):
        return holds_token([*value.keys(), *value.values()])
    if isinstance(value, tuple | list):
        return any(holds_token(item) for item in value)
    return False


def assert_no_frame_holds_the_token(error: BaseException) -> None:
    frames = 0
    for current in chain(error):
        traceback = current.__traceback__
        while traceback is not None:
            frames += 1
            for name, value in traceback.tb_frame.f_locals.items():
                assert not holds_token(value), name
            traceback = traceback.tb_next
    assert frames


def assert_clean_chain(error: PidgeyError, kind: type[BaseException]) -> None:
    assert isinstance(error.__cause__, kind)
    assert error.__context__ is None
    for current in chain(error)[1:]:
        assert current.__traceback__ is None
    assert_no_frame_holds_the_token(error)
    for current in chain(error):
        assert AWKWARD not in str(current) + repr(current)


def test_the_client_shows_only_its_base_url():
    client = make("https://pidgey.example.com/")

    assert repr(client) == "PidgeyClient(base_url='https://pidgey.example.com')"
    assert AWKWARD not in str(vars(client))


@pytest.mark.parametrize("protocol", range(pickle.HIGHEST_PROTOCOL + 1))
def test_the_client_cannot_be_pickled(protocol):
    with pytest.raises(TypeError):
        pickle.dumps(make("https://pidgey.example.com"), protocol)


@pytest.mark.parametrize("duplicate", [copy.copy, copy.deepcopy])
def test_the_client_cannot_be_copied(duplicate):
    with pytest.raises(TypeError):
        duplicate(make("https://pidgey.example.com"))


def test_connect_failure(refused_port):
    error = failure(make(f"http://127.0.0.1:{refused_port}"))

    assert_clean_chain(error, ConnectionRefusedError)
    assert "refused" in str(error.__cause__).lower()


def test_read_timeout(server):
    server.expect(stall())

    error = failure(make(server.base_url, timeout=0.2))

    assert_clean_chain(error, TimeoutError)
    assert str(error.__cause__) == "timed out"


def test_malformed_body(server):
    server.expect(respond(200, "{broken"))

    error = failure(make(server.base_url))

    assert_clean_chain(error, json.JSONDecodeError)
    assert "Expecting property name" in str(error.__cause__)


def test_dropped_connection(server):
    server.expect(drop())

    assert_clean_chain(failure(make(server.base_url)), ConnectionError)


def test_retried_attempts_leave_no_token_behind(server):
    server.expect(drop(), drop(), drop())
    options = {"max_retries": 2, "retry_delay": 0, "retry_ambiguous": True}

    error = failure(make(server.base_url, **options))

    assert_clean_chain(error, ConnectionError)
    assert len(server.requests) == 3


@pytest.mark.parametrize(
    "status_line",
    [f"Bearer {AWKWARD}", f"HTTP/{AWKWARD} 200 OK"],
    ids=["status line", "protocol"],
)
def test_token_echoed_in_the_status_line(server, status_line):
    server.expect(raw(f"{status_line}\r\n\r\n".encode()))

    error = failure(make(server.base_url))

    cause = error.__cause__
    assert cause is not None
    assert "[redacted]" in str(cause)
    assert AWKWARD not in str(cause) + repr(cause.args)
    assert not holds_token(vars(cause))


def test_the_debug_level_of_http_client_prints_nothing(server, monkeypatch, capsys):
    monkeypatch.setattr(http.client.HTTPConnection, "debuglevel", 1)
    server.expect(respond(200, SUCCESS))

    make(server.base_url).send(**MESSAGE)

    assert capsys.readouterr().out == ""


def test_bad_option_frames():
    with pytest.raises(PidgeyError) as caught:
        make("ftp://pidgey.example.com")

    assert_no_frame_holds_the_token(caught.value)


@pytest.mark.parametrize(
    "token",
    ["pdg_short", "pdg_example\r\nX-Injected: 1", "pdg_exämple_012345"],
    ids=["short", "newline", "non-ascii"],
)
def test_an_invalid_token_is_refused_without_being_shown(token):
    with pytest.raises(PidgeyError) as caught:
        PidgeyClient(token=token, base_url="https://pidgey.example.com")

    assert caught.value.code == "CLIENT_CONFIGURATION"
    assert token not in caught.value.message


def forms(token: str) -> list[str]:
    """The raw, JSON-escaped, PHP-escaped and URL-encoded (both hex cases) forms."""
    escaped = json.dumps(token)[1:-1]
    encoded = quote(token, safe="")
    lower = re.sub("%[0-9A-F]{2}", lambda match: match.group().lower(), encoded)
    return [token, escaped, escaped.replace("/", "\\/"), encoded, lower]


def filled(index: int, token: str, body: dict[str, Any]) -> str:
    """The JSON of ``body``, each ``ECHO`` replaced by one form of the token."""
    form = forms(token)[index]
    # The two escaped forms go in as they are: that is how a JSON string holds them.
    text = form if index in (1, 2) else json.dumps(form)[1:-1]
    return json.dumps(body).replace("ECHO", text)


def echo_bodies(index: int):
    """A success and an error body that echo the ``index``-th form of the token."""

    def success(token):
        return 200, filled(index, token, {**SUCCESS, "echo": "a ECHO b"})

    def error(token):
        smtp = {"code": 550, "message": "ECHO"}
        body = envelope(502, "SMTP_REJECTED", "ECHO", details=["ECHO"], smtp=smtp)
        return 502, filled(index, token, body)

    return success, error


@pytest.mark.parametrize("index", range(5), ids=["raw", "json", "php", "url", "url-lower"])
def test_an_echoed_token_is_redacted_everywhere(server, index):
    success, error_body = echo_bodies(index)
    server.expect(echo_token(success), echo_token(error_body))
    client = make(server.base_url)

    result = client.send(**MESSAGE)
    error = failure(client)

    assert result["echo"] == "a [redacted] b"  # type: ignore[typeddict-item]
    assert (error.message, error.details) == ("[redacted]", ["[redacted]"])
    assert error.smtp == {"code": 550, "message": "[redacted]"}
    assert error.body is not None
    assert error.body.count("[redacted]") == 3


@pytest.mark.parametrize(("status", "code", "possibly_sent"), ERROR_CASES[:3])
def test_errors_do_not_show_the_token(server, status, code, possibly_sent):
    server.expect(respond(status, envelope(status, code, "boom")))

    error = failure(make(server.base_url))

    assert AWKWARD not in str(error) + repr(error) + str(vars(error))
