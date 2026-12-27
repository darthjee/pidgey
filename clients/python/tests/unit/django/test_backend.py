"""Sending through Django's mail API, against the local server."""

import json
import logging
from collections.abc import Iterator
from typing import Any

import django
import pytest
from django.core.exceptions import ImproperlyConfigured
from django.core.mail import (
    EmailMessage,
    EmailMultiAlternatives,
    get_connection,
    send_mail,
    send_mass_mail,
)
from django.test import override_settings

from pidgey_client import PidgeyError
from pidgey_client.django import EmailBackend, UnsupportedMessageError
from pidgey_client.django._cache import _CACHE
from tests.support.fixtures import SUCCESS, TOKEN, envelope
from tests.support.server import respond
from tests.support.user_agent import assert_recognized_user_agent

BACKEND = "pidgey_client.django.EmailBackend"
SENT = respond(200, SUCCESS)
REFUSED = respond(502, envelope(502, "SMTP_REJECTED", "no such user ann@example.com"))


@pytest.fixture
def pidgey(server) -> Iterator[None]:
    with override_settings(PIDGEY_BASE_URL=server.base_url, PIDGEY_TOKEN=TOKEN):
        yield


def message(*to: str, **fields: Any) -> EmailMessage:
    return EmailMessage("Secret subject", "Secret body", to=list(to), **fields)


def bodies(server) -> list[dict[str, Any]]:
    return [json.loads(request.body) for request in server.requests]


def recipients(server) -> list[str]:
    return [body["to"] for body in bodies(server)]


def test_send_mail_sends_one_request(server, pidgey):
    server.expect(SENT)

    assert send_mail("Hello", "Hi!", "from@example.com", ["ann@example.com"]) == 1

    assert bodies(server) == [{"to": "ann@example.com", "subject": "Hello", "text": "Hi!"}]


def test_the_server_recognizes_the_user_agent_of_the_backend(server, pidgey):
    server.expect(SENT)

    send_mail("Hello", "Hi!", None, ["ann@example.com"])

    assert_recognized_user_agent(server.requests[0].headers["User-Agent"])


def test_send_mail_with_html_sends_both_bodies(server, pidgey):
    server.expect(SENT)

    send_mail("Hello", "Hi!", None, ["ann@example.com"], html_message="<p>Hi!</p>")

    assert bodies(server)[0] == {
        "to": "ann@example.com",
        "subject": "Hello",
        "text": "Hi!",
        "html": "<p>Hi!</p>",
    }


def test_send_mass_mail_sends_each_message(server, pidgey):
    server.expect(SENT, SENT)
    datatuple = [("Hello", "Hi!", None, [to]) for to in ("ann@example.com", "bob@example.com")]

    assert send_mass_mail(datatuple) == 2

    assert recipients(server) == ["ann@example.com", "bob@example.com"]


def test_the_empty_credentials_of_django_are_accepted(pidgey):
    assert get_connection(username=None, password=None).send_messages([]) == 0


@pytest.mark.parametrize("credential", ["auth_user", "auth_password"])
def test_smtp_credentials_are_refused(server, pidgey, credential):
    credentials: dict[str, Any] = {credential: "hidden-value"}

    with pytest.raises(TypeError, match="auth_user or auth_password") as raised:
        send_mail("Hello", "Hi!", None, ["ann@example.com"], **credentials)

    assert "hidden-value" not in str(raised.value)
    assert server.requests == []


def test_each_recipient_gets_a_request_in_order(server, pidgey):
    server.expect(SENT, SENT, SENT)
    email = EmailMultiAlternatives(
        "Hello", "Hi!", to=["Bob <bob@example.com>"], cc=["cat@example.com"], bcc=["al@example.com"]
    )

    assert email.send() == 1

    assert recipients(server) == ["bob@example.com", "cat@example.com", "al@example.com"]
    assert len({request.headers["Idempotency-Key"] for request in server.requests}) == 3
    assert server.connections == 1


def test_the_count_is_of_messages(server, pidgey):
    server.expect(SENT, SENT, SENT)
    batch = [message("ann@example.com", "bob@example.com"), message(), message("cat@example.com")]

    assert get_connection().send_messages(batch) == 2

    assert len(server.requests) == 3


@pytest.mark.parametrize("batch", [[], None, [EmailMessage("Hello", "Hi!")]])
def test_nothing_to_send(server, pidgey, batch):
    assert EmailBackend().send_messages(batch) == 0

    assert server.requests == []


def test_a_message_without_recipients_is_not_sent(pidgey):
    assert message().send() == 0


def test_the_first_failure_stops_the_batch(server, pidgey):
    server.expect(SENT, REFUSED)
    batch = [message("al@example.com", "ann@example.com", "bob@example.com"), message("c@x.com")]

    with pytest.raises(PidgeyError) as raised:
        get_connection().send_messages(batch)

    error = raised.value
    assert (error.code, error.status_code, error.possibly_sent) == ("SMTP_REJECTED", 502, False)
    assert error.message == "no such user ann@example.com"
    assert recipients(server) == ["al@example.com", "ann@example.com"]


def test_an_ambiguous_failure_keeps_possibly_sent(server, pidgey):
    server.expect(respond(504, envelope(504, "SMTP_TIMEOUT", "slow")))

    with pytest.raises(PidgeyError) as raised:
        message("ann@example.com").send()

    assert raised.value.possibly_sent is True


def test_fail_silently_goes_on_and_logs_without_the_message(server, pidgey, caplog):
    server.expect(SENT, REFUSED, SENT, SENT, respond(504, envelope(504, "SMTP_TIMEOUT", "slow")))
    batch = [
        message("al@example.com", "ann@example.com", "bob@example.com"),
        message("cat@example.com"),
        message("dan@example.com"),
    ]

    assert get_connection(fail_silently=True).send_messages(batch) == 1

    assert len(server.requests) == 5
    assert [(record.name, record.levelno) for record in caplog.records] == [
        ("pidgey_client.django", logging.WARNING)
    ] * 2
    assert [record.getMessage() for record in caplog.records] == [
        "Pidgey send failed: code=SMTP_REJECTED status_code=502 possibly_sent=False "
        "message=0 recipient=1",
        "Pidgey send failed: code=SMTP_TIMEOUT status_code=504 possibly_sent=True "
        "message=2 recipient=0",
    ]
    for hidden in ("@", "Secret", "no such user", TOKEN):
        assert hidden not in caplog.text


@pytest.mark.parametrize(
    ("code", "logged"),
    [
        ("A" * 64, "A" * 64),
        ("A" * 65, "unrecognized"),
        ("HTTP_400\n", "unrecognized"),
        ("X\nWARNING forged line", "unrecognized"),
        ("ann@example.com", "unrecognized"),
        ("lower_case", "unrecognized"),
        ("", "unrecognized"),
    ],
    ids=["longest", "too-long", "newline-at-end", "forged-line", "address", "lower", "empty"],
)
def test_only_a_code_shaped_like_the_api_ones_is_logged(server, pidgey, caplog, code, logged):
    server.expect(respond(400, envelope(400, code, "no")))

    assert get_connection(fail_silently=True).send_messages([message("ann@example.com")]) == 0

    assert [record.getMessage() for record in caplog.records] == [
        f"Pidgey send failed: code={logged} status_code=400 possibly_sent=False "
        "message=0 recipient=0"
    ]


def test_send_mail_fail_silently_returns_zero(server, pidgey):
    server.expect(REFUSED)

    assert send_mail("Hello", "Hi!", None, ["ann@example.com"], fail_silently=True) == 0


def test_a_success_is_not_logged(server, pidgey, caplog):
    caplog.set_level(logging.DEBUG, logger="pidgey_client.django")
    server.expect(SENT)

    message("ann@example.com").send()

    assert caplog.records == []


@pytest.mark.parametrize("fail_silently", [False, True])
def test_a_refused_message_means_no_request(server, pidgey, fail_silently):
    batch = [message("ann@example.com"), message("bob@example.com", reply_to=["r@example.com"])]

    with pytest.raises(UnsupportedMessageError, match="Message 1"):
        get_connection(fail_silently=fail_silently).send_messages(batch)

    assert server.requests == []


def test_a_connection_is_reused_across_sends(server, pidgey):
    server.expect(SENT, SENT, SENT)

    with get_connection() as connection:
        assert connection.open() is False
        assert message("ann@example.com", connection=connection).send() == 1
        assert connection.send_messages([message("bob@example.com")]) == 1
    connection.close()

    assert connection.send_messages([message("cat@example.com")]) == 1
    assert server.connections == 1


def test_two_send_mail_share_one_client_and_connection(server, pidgey):
    server.expect(SENT, SENT)

    for to in ("ann@example.com", "bob@example.com"):
        assert send_mail("Hello", "Hi!", None, [to]) == 1

    assert server.connections == 1
    assert EmailBackend()._client is EmailBackend()._client
    assert len(_CACHE._state.entries) == 1


def test_the_repr_shows_no_option(server, pidgey):
    text = repr(EmailBackend(timeout=12.5))

    assert TOKEN not in text
    assert server.base_url not in text
    assert "12.5" not in text


def test_the_arguments_of_a_django_mailer_are_accepted(server, pidgey):
    server.expect(REFUSED)

    backend = EmailBackend(alias="default", fail_silently=True, _ignore_unknown_kwargs={"x"})

    assert backend.send_messages([message("ann@example.com")]) == 0


@pytest.mark.parametrize("make", [EmailBackend, get_connection], ids=["class", "get_connection"])
def test_the_integration_is_on_every_request_of_the_fan_out(server, pidgey, make):
    server.expect(SENT, SENT, SENT)
    batch = [message("al@example.com", "ann@example.com"), message("bob@example.com")]

    assert make(integration="billing").send_messages(batch) == 2

    assert [body["integration"] for body in bodies(server)] == ["billing"] * 3


@pytest.mark.parametrize("options", [{}, {"integration": None}], ids=["absent", "None"])
def test_without_an_integration_no_field_is_sent(server, pidgey, options):
    server.expect(SENT)

    with override_settings(PIDGEY_INTEGRATION="billing"):
        EmailBackend(**options).send_messages([message("ann@example.com")])

    assert bodies(server) == [
        {"to": "ann@example.com", "subject": "Secret subject", "text": "Secret body"}
    ]


@pytest.mark.parametrize("integration", [1, b"billing"], ids=["int", "bytes"])
@pytest.mark.parametrize("fail_silently", [False, True])
def test_an_integration_that_is_not_a_str_is_refused(server, pidgey, fail_silently, integration):
    with pytest.raises(ImproperlyConfigured) as raised:
        EmailBackend(fail_silently=fail_silently, integration=integration)

    assert str(raised.value) == "integration must be a str or None"
    assert server.requests == []


def test_backends_with_different_integrations_share_one_client(server, pidgey):
    server.expect(SENT, SENT)
    backends = [EmailBackend(integration=slug) for slug in ("billing", "news")]

    for backend in backends:
        backend.send_messages([message("ann@example.com")])

    assert backends[0]._client is backends[1]._client
    assert [body["integration"] for body in bodies(server)] == ["billing", "news"]
    assert server.connections == 1


def test_an_unknown_integration_is_logged_without_the_slug(server, pidgey, caplog):
    server.expect(respond(422, envelope(422, "UNKNOWN_INTEGRATION", "no such hidden-slug")))
    backend = EmailBackend(fail_silently=True, integration="hidden-slug")

    assert backend.send_messages([message("ann@example.com")]) == 0

    assert [record.getMessage() for record in caplog.records] == [
        "Pidgey send failed: code=UNKNOWN_INTEGRATION status_code=422 possibly_sent=False "
        "message=0 recipient=0"
    ]
    assert "hidden-slug" not in caplog.text


@pytest.mark.skipif(django.VERSION < (6, 1), reason="MAILERS exists since Django 6.1")
def test_the_options_of_a_mailers_entry_select_the_integration(server):
    server.expect(SENT)
    options = {"base_url": server.base_url, "integration": "billing"}
    mailers = {"default": {"BACKEND": BACKEND, "OPTIONS": options}}

    with override_settings(MAILERS=mailers, PIDGEY_TOKEN=TOKEN):
        assert send_mail("Hello", "Hi!", None, ["ann@example.com"]) == 1

    assert bodies(server)[0]["integration"] == "billing"


@pytest.mark.skipif(django.VERSION < (6, 1), reason="MAILERS exists since Django 6.1")
def test_a_mailers_entry_configures_the_backend(server):
    server.expect(SENT, REFUSED)
    mailers = {"default": {"BACKEND": BACKEND, "OPTIONS": {"base_url": server.base_url}}}

    with override_settings(MAILERS=mailers, PIDGEY_TOKEN=TOKEN):
        assert send_mail("Hello", "Hi!", None, ["ann@example.com"]) == 1
        assert send_mail("Hello", "Hi!", None, ["ann@example.com"], fail_silently=True) == 0
