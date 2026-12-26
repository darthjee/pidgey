"""The generated types are current, and requests and fixtures match ``/v1``."""

import json
import subprocess
import sys
from pathlib import Path
from typing import Any

import pytest
from jsonschema import Draft202012Validator
from referencing import Registry, Resource
from referencing.jsonschema import DRAFT202012

from pidgey_client import PidgeyClient
from tests.support.fixtures import ERROR_CASES, SUCCESS, TOKEN, envelope
from tests.support.server import respond

PROJECT = Path(__file__).resolve().parents[2]
OPENAPI = PROJECT.parents[1] / "source" / "openapi" / "v1.json"
DOCUMENT: dict[str, Any] = json.loads(OPENAPI.read_text(encoding="utf-8"))
GENERATOR_ARGUMENTS = [
    "--input", "../../source/openapi/v1.json",
    "--input-file-type", "openapi",
    "--output-model-type", "typing.TypedDict",
    "--formatters", "ruff-check", "ruff-format",
    "--disable-timestamp",
    "--target-python-version", "3.11",
]  # fmt: skip


def validate(instance: object, pointer: str) -> None:
    resource = Resource.from_contents(DOCUMENT, default_specification=DRAFT202012)
    registry: Registry[Any] = Registry().with_resource("urn:pidgey", resource)
    schema = {"$ref": f"urn:pidgey#{pointer}"}
    Draft202012Validator(schema, registry=registry).validate(instance)


def response_schema(status: int) -> str:
    response = DOCUMENT["paths"]["/v1/messages"]["post"]["responses"][str(status)]
    pointer = response.get("$ref", f"#/paths/~1v1~1messages/post/responses/{status}")[1:]
    return f"{pointer}/content/application~1json/schema"


def test_types_are_up_to_date(tmp_path):
    output = tmp_path / "_types_v1.py"
    command = [sys.executable, "-m", "datamodel_code_generator", *GENERATOR_ARGUMENTS]

    subprocess.run([*command, "--output", str(output)], cwd=PROJECT, check=True)  # noqa: S603

    committed = PROJECT / "src" / "pidgey_client" / "_types_v1.py"
    assert output.read_text(encoding="utf-8") == committed.read_text(encoding="utf-8")


@pytest.mark.parametrize(
    "bodies",
    [
        {"text": "Hi!"},
        {"html": "<p>Hi!</p>"},
        {"text": "Olá", "html": "<p>日本</p>"},
        {"text": "Hi!", "integration": "billing"},
    ],
    ids=["text", "html", "both, non-ascii", "integration"],
)
def test_requests_match_the_document(server, bodies):
    server.expect(respond(200, SUCCESS))
    client = PidgeyClient(token=TOKEN, base_url=server.base_url)

    client.send(to="user@example.com", subject="Assunto", **bodies)

    sent = json.loads(server.requests[0].body)
    validate(sent, "/components/schemas/SendMessageRequest")
    assert set(sent) <= set(DOCUMENT["components"]["schemas"]["SendMessageRequest"]["properties"])


def test_success_fixture_matches_the_document():
    validate(SUCCESS, response_schema(200))


@pytest.mark.parametrize(("status", "code", "possibly_sent"), ERROR_CASES)
def test_error_fixtures_match_the_document(status, code, possibly_sent):
    validate(envelope(status, code, "boom"), response_schema(status))
