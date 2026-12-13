"""Django's ``send_mail`` through the backend, against a real Pidgey and Mailpit."""

from django.core.mail import send_mail
from django.test import override_settings

from tests.integration.conftest import Integration
from tests.integration.support import RECIPIENT, unique_subject, wait_for_message


def test_send_mail_reaches_the_mail_server(integration: Integration) -> None:
    subject = unique_subject("pidgey-python django")

    with override_settings(
        PIDGEY_BASE_URL=integration.url,
        PIDGEY_TOKEN=integration.token,
        PIDGEY_ALLOW_INSECURE_HTTP=True,
        PIDGEY_MAX_RETRIES=0,
    ):
        sent = send_mail(subject, "Hello from the Django integration test.", None, [RECIPIENT])
    message = wait_for_message(integration.mailpit_url, subject)

    assert sent == 1
    assert [address["Address"] for address in message["To"]] == [RECIPIENT]
