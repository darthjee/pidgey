import math
from typing import Any

import pytest

from pidgey_client import PidgeyClient, PidgeyError
from tests.support.fixtures import TOKEN


def client(**options: Any) -> PidgeyClient:
    return PidgeyClient(**{"token": TOKEN, "base_url": "https://pidgey.example.com", **options})


def refusal(**options: Any) -> PidgeyError:
    with pytest.raises(PidgeyError) as caught:
        client(**options)
    error = caught.value
    assert (error.code, error.possibly_sent) == ("CLIENT_CONFIGURATION", False)
    assert TOKEN not in error.message
    return error


@pytest.mark.parametrize(
    "base_url",
    [
        None,
        "",
        "pidgey.example.com",
        "ftp://pidgey.example.com",
        "https://",
        "https://user:pass@pidgey.example.com",
        "https://@pidgey.example.com",
        "https://pidgey.example.com?a=1",
        "https://pidgey.example.com?",
        "https://pidgey.example.com#a",
        "https://pidgey.example.com:port",
        "https://pidgey.example.com:70000",
        "https://[::1",
        "https://pidgey example.com",
        "https://pidgey.example.com/\r\n",
        "https://pidgey.example.com/é",
    ],
)
def test_base_url_refusals(base_url):
    error = refusal(base_url=base_url)

    assert "example" not in error.message


@pytest.mark.parametrize(
    "base_url",
    [
        "http://localhost",
        "http://LOCALHOST:8080",
        "http://127.0.0.1",
        "http://127.9.8.7",
        "http://[::1]:8080",
    ],
)
def test_cleartext_exempt_hosts(base_url):
    assert repr(client(base_url=base_url))


@pytest.mark.parametrize(
    "host",
    [
        "pidgey.example.com",
        "localhost.",
        "a.localhost",
        "[::ffff:127.0.0.1]",
        "0.0.0.0",  # noqa: S104 - a URL, nothing binds it
        "127.1",
        "10.0.0.1",
        "[::2]",
    ],
)
def test_cleartext_needs_the_opt_in_elsewhere(host):
    assert "clear text" in refusal(base_url=f"http://{host}").message
    assert repr(client(base_url=f"http://{host}", allow_insecure_http=True))


def test_trailing_slash_is_dropped_and_prefix_kept():
    kept = client(base_url="https://pidgey.example.com:8443/pidgey/")

    assert repr(kept) == "PidgeyClient(base_url='https://pidgey.example.com:8443/pidgey')"


@pytest.mark.parametrize(
    ("name", "value"),
    [
        ("token", None),
        ("token", "short"),
        ("token", "x" * 8 + "\n" + "x" * 8),
        ("allow_insecure_http", 1),
        ("retry_ambiguous", 0),
        ("max_retries", -1),
        ("max_retries", True),
        ("max_retries", 1.0),
        ("retry_delay", -0.1),
        ("retry_delay", True),
        ("retry_delay", math.inf),
        ("retry_delay", math.nan),
        ("retry_delay", "1"),
        ("timeout", 0),
        ("timeout", None),
        ("timeout", True),
        ("timeout", math.inf),
        ("total_timeout", 0),
        ("total_timeout", True),
        ("total_timeout", math.nan),
    ],
)
def test_option_refusals(name, value):
    refusal(**{name: value})


@pytest.mark.parametrize(
    "options",
    [
        {"max_retries": 0, "retry_delay": 0, "retry_ambiguous": True},
        {"timeout": 1, "total_timeout": 2.5},
        {"timeout": 10**400, "total_timeout": 10**400},
    ],
    ids=["retries", "timeouts", "huge timeouts"],
)
def test_accepted_options(options):
    assert client(**options)


def test_there_is_no_positional_argument():
    with pytest.raises(TypeError):
        PidgeyClient(TOKEN, "https://pidgey.example.com")  # type: ignore[call-arg]
