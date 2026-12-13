"""The ``PIDGEY_*`` settings, the keyword overrides and the configuration errors."""

from collections.abc import Iterator
from typing import Any

import pytest
from django.core.exceptions import ImproperlyConfigured
from django.core.mail import get_connection
from django.test import override_settings

from pidgey_client import PidgeyError
from pidgey_client.django import EmailBackend
from tests.support.fixtures import MESSAGE, SUCCESS, TOKEN, envelope
from tests.support.server import respond, stall

URL = "http://pidgey.example.com"
TEMPORARY = respond(503, envelope(503, "SMTP_TEMPORARY_FAILURE", "busy"))
AMBIGUOUS = respond(504, envelope(504, "SMTP_TIMEOUT", "slow"))


@pytest.fixture
def pidgey(server) -> Iterator[None]:
    with override_settings(
        PIDGEY_BASE_URL=server.base_url,
        PIDGEY_TOKEN=TOKEN,
        PIDGEY_ALLOW_INSECURE_HTTP=True,
    ):
        yield


def backend(keyword: str, value: Any) -> EmailBackend:
    overrides: dict[str, Any] = {keyword: value}
    return EmailBackend(**overrides)


def send(connection: EmailBackend) -> Any:
    with connection._client as client:
        return client.send(**MESSAGE)


def failure(connection: EmailBackend) -> PidgeyError:
    with pytest.raises(PidgeyError) as raised:
        send(connection)
    return raised.value


def test_the_url_and_the_token_come_from_the_settings(server, pidgey):
    server.expect(respond(200, SUCCESS))

    send(EmailBackend())

    assert server.requests[0].path == "/v1/messages"
    assert server.requests[0].headers["Authorization"] == f"Bearer {TOKEN}"


def test_an_absent_setting_keeps_the_default_of_the_library(pidgey):
    with override_settings(EMAIL_TIMEOUT=7):
        client = EmailBackend()._client

    assert (client._timeout, client._total_timeout, client._max_retries) == (30.0, None, 2)
    assert (client._retry_delay, client._retry_ambiguous) == (0.5, False)


@pytest.mark.parametrize(
    ("setting", "keyword", "attribute", "configured", "override"),
    [
        ("PIDGEY_TIMEOUT", "timeout", "_timeout", 3.0, 4.0),
        ("PIDGEY_TOTAL_TIMEOUT", "total_timeout", "_total_timeout", 5.0, 6.0),
        ("PIDGEY_MAX_RETRIES", "max_retries", "_max_retries", 4, 0),
        ("PIDGEY_RETRY_DELAY", "retry_delay", "_retry_delay", 0.25, 0),
        ("PIDGEY_RETRY_AMBIGUOUS", "retry_ambiguous", "_retry_ambiguous", True, False),
    ],
)
def test_a_setting_reaches_the_client_and_a_keyword_wins(
    pidgey, setting, keyword, attribute, configured, override
):
    with override_settings(**{setting: configured}):
        assert getattr(EmailBackend()._client, attribute) == configured
        assert getattr(backend(keyword, None)._client, attribute) == configured
        assert getattr(backend(keyword, override)._client, attribute) == override


def test_the_base_url_keyword_wins(server, pidgey):
    server.expect(respond(200, SUCCESS))

    with override_settings(PIDGEY_BASE_URL=URL):
        send(EmailBackend(base_url=server.base_url))

    assert len(server.requests) == 1


def test_the_retry_settings_drive_the_retries(server, pidgey, sleeps):
    server.expect(AMBIGUOUS, TEMPORARY)

    with override_settings(
        PIDGEY_MAX_RETRIES=1, PIDGEY_RETRY_DELAY=0.25, PIDGEY_RETRY_AMBIGUOUS=True
    ):
        error = failure(EmailBackend())

    assert error.code == "SMTP_TEMPORARY_FAILURE"
    assert len(server.requests) == 2
    assert sleeps == [0.25]


@pytest.mark.parametrize("setting", ["PIDGEY_TIMEOUT", "PIDGEY_TOTAL_TIMEOUT"])
def test_a_timeout_setting_bounds_the_send(server, pidgey, setting):
    server.expect(stall())

    with override_settings(**{setting: 0.2}):
        error = failure(EmailBackend())

    assert (error.code, error.possibly_sent) == ("NETWORK_ERROR", True)


def test_cleartext_needs_the_setting_or_the_keyword():
    with override_settings(PIDGEY_BASE_URL=URL, PIDGEY_TOKEN=TOKEN):
        with pytest.raises(ImproperlyConfigured, match="clear text"):
            EmailBackend()

        EmailBackend(allow_insecure_http=True)
        with override_settings(PIDGEY_ALLOW_INSECURE_HTTP=True):
            EmailBackend()
            with pytest.raises(ImproperlyConfigured, match="clear text"):
                EmailBackend(allow_insecure_http=False)


@pytest.mark.parametrize("name", ["PIDGEY_BASE_URL", "PIDGEY_TOKEN"])
@pytest.mark.parametrize("value", ["absent", None, ""])
@pytest.mark.parametrize("fail_silently", [False, True])
def test_a_missing_required_setting_is_refused(name, value, fail_silently):
    configured = {"PIDGEY_BASE_URL": URL, "PIDGEY_TOKEN": TOKEN, name: value}
    if value == "absent":
        del configured[name]

    with override_settings(**configured), pytest.raises(ImproperlyConfigured, match=name):
        EmailBackend(fail_silently=fail_silently)


@pytest.mark.parametrize(
    ("setting", "value"),
    [
        ("PIDGEY_BASE_URL", "ftp://pidgey.example.com"),
        ("PIDGEY_BASE_URL", 8),
        ("PIDGEY_TOKEN", "short"),
        ("PIDGEY_TOKEN", 8),
        ("PIDGEY_TIMEOUT", None),
        ("PIDGEY_MAX_RETRIES", "2"),
    ],
)
@pytest.mark.parametrize("fail_silently", [False, True])
def test_an_invalid_setting_is_refused(setting, value, fail_silently):
    configured = {"PIDGEY_BASE_URL": "https://pidgey.example.com", "PIDGEY_TOKEN": TOKEN}
    configured[setting] = value

    with override_settings(**configured), pytest.raises(ImproperlyConfigured) as raised:
        EmailBackend(fail_silently=fail_silently)

    assert isinstance(raised.value.__cause__, PidgeyError)
    assert raised.value.__cause__.code == "CLIENT_CONFIGURATION"
    assert TOKEN not in str(raised.value)
    assert "pidgey.example.com" not in str(raised.value)


def test_get_connection_passes_the_overrides(pidgey):
    connection = get_connection(timeout=9.0, fail_silently=True)

    assert isinstance(connection, EmailBackend)
    assert (connection._client._timeout, connection.fail_silently) == (9.0, True)


def test_get_connection_takes_no_token(pidgey):
    with pytest.raises(TypeError, match="token") as raised:
        get_connection(token=TOKEN)

    assert TOKEN not in str(raised.value)


def test_the_repr_shows_no_option(pidgey):
    assert TOKEN not in repr(EmailBackend())
    assert "127.0.0.1" not in repr(EmailBackend())
