"""The Mailpit helpers of the integration tests.

A port of ``findMessages`` and ``waitForMessage`` of ``clients/scripts/integration_support.mjs``.
"""

import json
import time
import urllib.parse
import urllib.request
from typing import Any
from uuid import uuid4

RECIPIENT = "integration@example.com"
_POLL_SECONDS = 0.25


def unique_subject(prefix: str) -> str:
    """A subject no other run can share."""
    return f"{prefix} {uuid4()}"


def find_messages(mailpit_url: str, subject: str) -> list[dict[str, Any]]:
    """The Mailpit messages whose subject equals the given one."""
    unquoted = subject.replace('"', "")
    query = urllib.parse.quote(f'subject:"{unquoted}"', safe="")
    with urllib.request.urlopen(f"{mailpit_url}/api/v1/search?query={query}", timeout=10) as answer:
        messages = json.load(answer).get("messages") or []
    return [message for message in messages if message["Subject"] == subject]


def wait_for_message(mailpit_url: str, subject: str, timeout: float = 10.0) -> dict[str, Any]:
    """Waits for the single Mailpit message with the given subject."""
    deadline = time.monotonic() + timeout
    messages = find_messages(mailpit_url, subject)
    while not messages and time.monotonic() < deadline:
        time.sleep(_POLL_SECONDS)
        messages = find_messages(mailpit_url, subject)
    assert messages, f'no Mailpit message with subject "{subject}" after {timeout} s'
    assert len(messages) == 1, (
        f'expected one Mailpit message with subject "{subject}", found {len(messages)}'
    )
    return messages[0]
