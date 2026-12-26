"""Gating, seed and client of the integration tests, which need a running Pidgey.

The seed is a port of ``clients/scripts/integration_seed.mjs``. The tokens stay in the
memory of the test process: no file, no environment variable, nothing printed.
"""

import json
import os
import urllib.error
import urllib.request
from collections.abc import Callable, Iterator
from dataclasses import dataclass, field
from http.client import HTTPMessage
from typing import Any
from uuid import uuid4

import pytest

from pidgey_client import PidgeyClient

_URL_VARIABLE = "PIDGEY_INTEGRATION_URL"
_MAILPIT_VARIABLE = "PIDGEY_INTEGRATION_MAILPIT_URL"
_PASSWORD = "integration-secret-1"


@dataclass(frozen=True)
class Integration:
    """The running stack and the seeded tokens, which no ``repr`` shows."""

    url: str
    mailpit_url: str
    token: str = field(repr=False)
    revoked_token: str = field(repr=False)
    no_connection_token: str = field(repr=False)
    two_integrations_token: str = field(repr=False)


class SeedError(Exception):
    """A failed seed request: method, path, status and error code only."""


def _environment() -> tuple[str, str]:
    """The URLs of Pidgey and Mailpit.

    With one missing, the tests are skipped, or fail when ``PIDGEY_INTEGRATION`` is
    ``required``. Both outcomes name the variables, never a value.
    """
    values = {
        name: os.environ.get(name, "").rstrip("/") for name in (_URL_VARIABLE, _MAILPIT_VARIABLE)
    }
    missing = ", ".join(name for name, value in values.items() if not value)
    if not missing:
        return values[_URL_VARIABLE], values[_MAILPIT_VARIABLE]
    if os.environ.get("PIDGEY_INTEGRATION") == "required":
        pytest.fail(f"Missing integration environment variable(s): {missing}", pytrace=False)
    pytest.skip(f"no integration stack: set {missing}")


def _error_code(text: bytes) -> str:
    try:
        return str(json.loads(text)["error"]["code"])
    except (ValueError, KeyError, TypeError):
        return "no error code"


def _call(
    base_url: str,
    method: str,
    path: str,
    *,
    body: dict[str, Any] | None = None,
    cookie: str | None = None,
) -> tuple[Any, HTTPMessage]:
    """Calls the Pidgey JSON API; returns the parsed body and the headers of a 2xx."""
    headers = {"Accept": "application/json"}
    data = None
    if body is not None:
        headers["Content-Type"] = "application/json"
        data = json.dumps(body).encode()
    if cookie is not None:
        headers["Cookie"] = cookie
    request = urllib.request.Request(f"{base_url}{path}", data=data, headers=headers, method=method)
    # ``from None``: the traceback must not show the response.
    try:
        with urllib.request.urlopen(request, timeout=30) as response:
            text = response.read()
            return json.loads(text) if text else None, response.headers
    except urllib.error.HTTPError as error:
        code = _error_code(error.read())
        raise SeedError(f"{method} {path} answered {error.code} {code}") from None
    except OSError as error:
        reason = getattr(error, "reason", error)
        raise SeedError(f"{method} {path} could not be sent ({reason})") from None


def _register(base_url: str, label: str) -> str:
    """Registers an organization with its first user; returns its session cookie."""
    suffix = uuid4().hex[:12]
    _, headers = _call(
        base_url,
        "POST",
        "/auth/register.json",
        body={
            "username": f"integration-{label}-{suffix}",
            "email": f"integration-{label}-{suffix}@example.com",
            "password": _PASSWORD,
            "organizationName": f"Integration {label} {suffix}",
        },
    )
    for header in headers.get_all("Set-Cookie", []):
        pair = str(header).partition(";")[0].strip()
        if pair.startswith("access_token="):
            return pair
    raise SeedError("POST /auth/register.json set no access_token cookie")


def _default_integration_id(base_url: str, cookie: str) -> int:
    body, _ = _call(base_url, "GET", "/integrations.json", cookie=cookie)
    for integration in body["integrations"]:
        if integration["slug"] == "default":
            return int(integration["id"])
    raise SeedError("GET /integrations.json listed no default integration")


def _create_integration(base_url: str, cookie: str, slug: str) -> int:
    body, _ = _call(
        base_url, "POST", "/integrations.json", cookie=cookie, body={"name": slug, "slug": slug}
    )
    return int(body["integration"]["id"])


def _connect_mailpit(base_url: str, cookie: str, integration_id: int, from_address: str) -> None:
    """Gives the integration an active SMTP connection to Mailpit."""
    connection, _ = _call(
        base_url,
        "POST",
        f"/integrations/{integration_id}/smtp-connections.json",
        cookie=cookie,
        body={
            "name": "Mailpit",
            "host": "mailpit-plain",
            "port": 2025,
            "encryption": "none",
            "fromAddress": from_address,
        },
    )
    connection_id = connection["smtpConnection"]["id"]
    _call(base_url, "POST", f"/smtp-connections/{connection_id}/activate.json", cookie=cookie)


def _create_token(base_url: str, cookie: str, name: str, *integration_ids: int) -> tuple[int, str]:
    """Creates a send token; returns its id and plain value."""
    body, _ = _call(
        base_url,
        "POST",
        "/api-tokens.json",
        cookie=cookie,
        body={"name": name, "scopes": ["send"], "integrationIds": list(integration_ids)},
    )
    return int(body["apiToken"]["id"]), str(body["apiToken"]["token"])


def _seed(url: str, mailpit_url: str) -> Integration:
    """Organization A sends through Mailpit; organization B has no SMTP connection."""
    cookie_a = _register(url, "a")
    integration_a = _default_integration_id(url, cookie_a)
    _connect_mailpit(url, cookie_a, integration_a, "noreply@example.com")

    _, token = _create_token(url, cookie_a, "integration active", integration_a)
    revoked_id, revoked_token = _create_token(url, cookie_a, "integration revoked", integration_a)
    _call(url, "DELETE", f"/api-tokens/{revoked_id}.json", cookie=cookie_a)

    # A second integration of organization A, which is not the lowest id of its token.
    billing = _create_integration(url, cookie_a, "billing")
    _connect_mailpit(url, cookie_a, billing, "billing@example.com")
    _, two_integrations_token = _create_token(
        url, cookie_a, "integration two integrations", integration_a, billing
    )

    cookie_b = _register(url, "b")
    integration_b = _default_integration_id(url, cookie_b)
    _, no_connection_token = _create_token(
        url, cookie_b, "integration no connection", integration_b
    )
    return Integration(
        url, mailpit_url, token, revoked_token, no_connection_token, two_integrations_token
    )


@pytest.fixture(scope="session", autouse=True)
def integration() -> Integration:
    """Seeds fresh organizations and tokens once per session."""
    url, mailpit_url = _environment()
    try:
        return _seed(url, mailpit_url)
    except SeedError as error:
        failure = f"integration seed: {error}"
    # Outside the ``except`` block and with no traceback: the frames of the seed hold the cookies.
    pytest.fail(failure, pytrace=False)


@pytest.fixture
def client_for(integration: Integration) -> Iterator[Callable[[str], PidgeyClient]]:
    """Builds clients of the running stack, without retries, and closes them."""
    clients: list[PidgeyClient] = []

    def build(token: str) -> PidgeyClient:
        client = PidgeyClient(
            token=token, base_url=integration.url, allow_insecure_http=True, max_retries=0
        )
        clients.append(client)
        return client

    yield build
    for client in clients:
        client.close()
