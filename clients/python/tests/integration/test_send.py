"""``PidgeyClient.send`` against a real Pidgey and Mailpit."""

from collections.abc import Callable

import pytest

from pidgey_client import PidgeyClient, PidgeyError
from tests.integration.conftest import Integration
from tests.integration.support import (
    RECIPIENT,
    find_messages,
    unique_subject,
    wait_for_message,
)

_TEXT = "Hello from the integration tests."

ClientFor = Callable[[str], PidgeyClient]


def _key_of(subject: str) -> str:
    return f"key-{subject}".replace(" ", "-")


def test_a_sent_message_reaches_the_mail_server(
    integration: Integration, client_for: ClientFor
) -> None:
    subject = unique_subject("pidgey-python send")

    result = client_for(integration.token).send(to=RECIPIENT, subject=subject, text=_TEXT)
    message = wait_for_message(integration.mailpit_url, subject)

    assert result["replayed"] is False
    assert [address["Address"] for address in message["To"]] == [RECIPIENT]


def test_the_selected_integration_sends_the_message(
    integration: Integration, client_for: ClientFor
) -> None:
    subject = unique_subject("pidgey-python selector")

    client_for(integration.two_integrations_token).send(
        to=RECIPIENT, subject=subject, text=_TEXT, integration="billing"
    )
    message = wait_for_message(integration.mailpit_url, subject)

    assert message["From"]["Address"] == "billing@example.com"


def test_an_unknown_integration_is_refused(integration: Integration, client_for: ClientFor) -> None:
    client = client_for(integration.two_integrations_token)

    with pytest.raises(PidgeyError) as excinfo:
        client.send(
            to=RECIPIENT,
            subject=unique_subject("pidgey-python unknown"),
            text=_TEXT,
            integration="no-such-integration",
        )

    assert excinfo.value.status_code == 422
    assert excinfo.value.code == "UNKNOWN_INTEGRATION"
    assert excinfo.value.possibly_sent is False


def test_the_same_key_and_body_replay_the_stored_answer(
    integration: Integration, client_for: ClientFor
) -> None:
    subject = unique_subject("pidgey-python replay")
    client = client_for(integration.token)

    client.send(to=RECIPIENT, subject=subject, text=_TEXT, idempotency_key=_key_of(subject))
    wait_for_message(integration.mailpit_url, subject)
    replay = client.send(
        to=RECIPIENT, subject=subject, text=_TEXT, idempotency_key=_key_of(subject)
    )

    assert replay["replayed"] is True
    assert len(find_messages(integration.mailpit_url, subject)) == 1


def test_the_same_key_with_another_body_is_refused(
    integration: Integration, client_for: ClientFor
) -> None:
    subject = unique_subject("pidgey-python reused")
    client = client_for(integration.token)
    client.send(to=RECIPIENT, subject=subject, text=_TEXT, idempotency_key=_key_of(subject))

    with pytest.raises(PidgeyError) as excinfo:
        client.send(
            to=RECIPIENT,
            subject=subject,
            text="A different body.",
            idempotency_key=_key_of(subject),
        )

    assert excinfo.value.status_code == 422
    assert excinfo.value.code == "IDEMPOTENCY_KEY_REUSED"


def test_an_organization_without_an_smtp_connection_is_refused(
    integration: Integration, client_for: ClientFor
) -> None:
    client = client_for(integration.no_connection_token)

    with pytest.raises(PidgeyError) as excinfo:
        client.send(to=RECIPIENT, subject=unique_subject("pidgey-python none"), text=_TEXT)

    assert excinfo.value.status_code == 409
    assert excinfo.value.code == "NO_SMTP_CONNECTION"
    assert excinfo.value.possibly_sent is False


def test_a_revoked_token_is_refused(integration: Integration, client_for: ClientFor) -> None:
    client = client_for(integration.revoked_token)

    with pytest.raises(PidgeyError) as excinfo:
        client.send(to=RECIPIENT, subject=unique_subject("pidgey-python revoked"), text=_TEXT)

    assert excinfo.value.status_code == 401
    assert excinfo.value.code == "UNAUTHORIZED"
