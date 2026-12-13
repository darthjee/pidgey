"""The mapping of Django messages to requests, and the refusals. No request is made."""

from email.headerregistry import Address
from typing import Any

import pytest
from django.core.mail import EmailMessage, EmailMultiAlternatives
from django.utils.translation import gettext_lazy

from pidgey_client.django import UnsupportedMessageError
from pidgey_client.django._mapping import Send, plan_batch

TO = "jane@example.com"


def message(**fields: Any) -> EmailMultiAlternatives:
    """A plain-text message to ``TO``, with any attribute replaced."""
    email = EmailMultiAlternatives("Hello", "Hi!", "from@example.com", [TO])
    for name, value in fields.items():
        setattr(email, name, value)
    return email


def plan(**fields: Any) -> list[Send]:
    return plan_batch([message(**fields)])[0]


def recipients(**fields: Any) -> list[str]:
    return [send.to for send in plan(**fields)]


def refusal(**fields: Any) -> str:
    with pytest.raises(UnsupportedMessageError) as raised:
        plan_batch([message(), message(**fields)])
    assert isinstance(raised.value, ValueError)
    assert raised.value.__context__ is None
    text = str(raised.value)
    assert text.startswith("Message 1 of the batch: ")
    assert "@" not in text
    return text


def test_a_plain_message_is_text_only():
    assert plan() == [Send(TO, "Hello", "Hi!", None)]


def test_a_message_without_alternatives_attribute_is_accepted():
    email = EmailMessage("Hello", "Hi!", to=[TO])

    assert plan_batch([email]) == [[Send(TO, "Hello", "Hi!", None)]]


def test_an_html_message_is_html_only():
    assert plan(content_subtype="html") == [Send(TO, "Hello", None, "Hi!")]


@pytest.mark.parametrize("mimetype", ["text/html", "text/html; charset=utf-8", "Text/HTML ;x=1"])
def test_a_plain_body_takes_an_html_alternative(mimetype):
    email = message()
    email.attach_alternative("<p>Hi!</p>", mimetype)

    assert plan_batch([email]) == [[Send(TO, "Hello", "Hi!", "<p>Hi!</p>")]]


@pytest.mark.parametrize("mimetype", ["text/plain", "TEXT/PLAIN; format=flowed"])
def test_an_html_body_takes_a_text_alternative(mimetype):
    email = message(content_subtype="html", body="<p>Hi!</p>")
    email.attach_alternative("Hi!", mimetype)

    assert plan_batch([email]) == [[Send(TO, "Hello", "Hi!", "<p>Hi!</p>")]]


def test_an_empty_body_is_sent_as_empty():
    email = message(body="")
    email.attach_alternative("<p>Hi!</p>", "text/html")

    assert plan_batch([email]) == [[Send(TO, "Hello", "", "<p>Hi!</p>")]]
    assert plan(body=None) == [Send(TO, "Hello", "", None)]


@pytest.mark.parametrize("kind", [bytes, bytearray, memoryview])
def test_bytes_bodies_are_decoded(kind):
    email = message(body=kind("Olá".encode()))
    email.attach_alternative(kind(b"<p>Hi!</p>"), "text/html")

    assert plan_batch([email]) == [[Send(TO, "Hello", "Olá", "<p>Hi!</p>")]]


def test_bytes_that_are_not_utf8_are_refused():
    assert "body holds bytes" in refusal(body=b"\xff secret")
    assert "alternatives holds bytes" in refusal(alternatives=[(b"\xff secret", "text/html")])
    assert "body holds bytes" in refusal(body=memoryview(b"\xff secret"))


@pytest.mark.parametrize("content_subtype", ["calendar", "PLAIN", "markdown"])
def test_another_content_subtype_is_refused(content_subtype):
    assert "content_subtype" in refusal(content_subtype=content_subtype)


@pytest.mark.parametrize(
    "fields",
    [
        {"alternatives": [("a", "text/html"), ("b", "text/html")]},
        {"alternatives": [("a", "text/plain")]},
        {"alternatives": [("a", "text/calendar")]},
        {"alternatives": [("a", "application/json")]},
        {"alternatives": [("a", "text/html")], "content_subtype": "html"},
    ],
    ids=["second", "same-as-plain", "other-text", "other", "same-as-html"],
)
def test_another_alternative_is_refused(fields):
    assert "alternatives may only" in refusal(**fields)


@pytest.mark.parametrize(
    ("field", "value"),
    [
        ("attachments", [("a.txt", "secret", "text/plain")]),
        ("reply_to", ["reply@example.com"]),
        ("extra_headers", {"Reply-To": "reply@example.com"}),
        ("extra_headers", {"Message-ID": "<1@example.com>"}),
        ("extra_headers", {"List-Unsubscribe": "<https://example.com>"}),
    ],
)
def test_what_cannot_be_carried_is_refused(field, value):
    text = refusal(**{field: value})

    assert f"{field} is not supported" in text
    assert "secret" not in text


def test_from_email_and_encoding_are_ignored():
    assert plan(from_email="Other <other@example.com>", encoding="latin-1") == plan()


@pytest.mark.parametrize(
    "address",
    [
        TO,
        "Jane <jane@example.com>",
        "<jane@example.com>",
        '"Doe, Jane: CEO" <jane@example.com>',
        "jane@example.com (note: hers)",
        "  jane@example.com ",
        ("Jane", TO),
        (None, TO),
        ("Jane", "Other <jane@example.com>"),
        gettext_lazy(TO),
        (gettext_lazy("Jane"), gettext_lazy(TO)),
        "Jane\tDoe <jane@example.com>",
        "jane@example.com\t",
        "J. Doe <jane@example.com>",
        "Jane <jane@example.com> (note: hers)",
        Address(addr_spec=TO),
        Address("Doe, Jane @ home", "jane", "example.com"),
    ],
)
def test_the_bare_address_is_sent(address):
    assert recipients(to=[address]) == [TO]


@pytest.mark.parametrize(
    ("recipient", "address"),
    [
        ('"a b"@x.com', '"a b"@x.com'),
        ('Jane <"a\\"<b>"@x.com>', '"a\\"<b>"@x.com'),
        (Address("Jane", "a b", "x.com"), '"a b"@x.com'),
        ("a@[IPv6:2001:db8::1]", "a@[IPv6:2001:db8::1]"),
        ("a@x..com", "a@x..com"),
        ("a@x.com (<other@example.com>)", "a@x.com"),
    ],
)
def test_the_address_is_sent_as_written(recipient, address):
    assert recipients(to=[recipient]) == [address]


@pytest.mark.parametrize("address", ["jane@exämple.com", "jäne@example.com"])
def test_the_api_validates_the_rest_of_an_address(address):
    assert recipients(to=[address]) == [address]


@pytest.mark.parametrize(
    "address",
    [
        "jane@example.com\r",
        "jane@example.com\nBcc: other@example.com",
        "Jane\n <jane@example.com>",
        ("Jane\r", TO),
        ("Jane", "jane@example.com\n"),
        "jane@example.com, john@example.com",
        ",jane@example.com",
        "jane@example.com,",
        "friends: jane@example.com;",
        "friends: jane@example.com",
        "friends: jane@example.com, john@example.com;",
        "friends:;",
        ("Jane", "friends: jane@example.com;"),
        "jane",
        " ",
        "Jane <>",
        "jane@example.com john@example.com",
        ("Jane",),
        ("Jane", TO, "extra"),
        ("Jane", [TO]),
        [TO],
        b"jane@example.com",
        # Each of these could be rewritten into another address, or read as one.
        "a b@example.com",
        "a@x.com\tb",
        "a@x.com b",
        "a@x.com .evil.org",
        "a @x.com",
        "a@ x.com",
        "a@x .com",
        "a(c)b@x.com",
        "a@x.com(c)b",
        "a@x(c).com",
        "a@x.com (a (nested) comment)",
        "a@x.com (one) (two)",
        "Jane <jane@exa mple.com>",
        ("Jane", "a@x.com b"),
        '"a@x.com',
        "junk <a@x.com",
        "<a@x.com>junk",
        "b@y.com <a@x.com>",
        "Doe, Jane <j@x.com>",
        "<@r.org:a@x.com>",
        "friends: <a@x.com>",
        '((x)") g: a@y.com; (")',
        "a@x.com\x00",
        "a\x7fb@x.com",
        Address(),
    ],
)
def test_what_is_not_one_address_is_refused(address):
    assert "a recipient in to, cc or bcc" in refusal(to=[address])


@pytest.mark.parametrize(
    "address",
    [
        "(" * 5000 + ")" * 5000 + " a@x.com",
        '"' + '\\"' * 16000,
        " " * 100_000 + "a b",
        '""' * 50_000 + "<",
        "a@x.com" + " " * 100_000 + "b",
    ],
    ids=["nested-comments", "unterminated-quote", "spaces", "quotes", "trailing"],
)
def test_a_hostile_recipient_is_refused(address):
    assert "a recipient in to, cc or bcc" in refusal(to=[address])


@pytest.mark.parametrize("field", ["to", "cc", "bcc"])
def test_every_recipient_list_is_checked(field):
    refusal(**{field: ["jane"]})


def test_the_recipients_fan_out_in_order():
    email = message(
        to=["b@example.com", "a@example.com"], cc=["c@example.com"], bcc=["d@example.com"]
    )

    sends = plan_batch([email])[0]

    assert [send.to for send in sends] == [f"{name}@example.com" for name in "bacd"]
    assert {send[1:] for send in sends} == {("Hello", "Hi!", None)}


def test_duplicates_are_dropped_with_the_local_part_exact():
    to = [TO, "Jane@example.com", "jane@EXAMPLE.com"]

    assert recipients(to=to, cc=["Jane <jane@example.com>"], bcc=["Jane@Example.Com"]) == [
        TO,
        "Jane@example.com",
    ]


def test_a_domain_that_is_not_ascii_is_not_case_folded():
    to = ["a@\u212a.com", "a@k.com"]  # the Kelvin sign lowers to "k"

    assert recipients(to=to) == to


def test_lazy_strings_are_converted():
    email = message(subject=gettext_lazy("Subject"), body=gettext_lazy("Body"))
    html: Any = gettext_lazy("<p>Body</p>")
    email.attach_alternative(html, "text/html")

    [send] = plan_batch([email])[0]

    assert send == Send(TO, "Subject", "Body", "<p>Body</p>")
    assert all(type(value) is str for value in send)


def test_a_message_without_recipients_plans_nothing():
    assert plan_batch([message(to=[]), message(), message(to=[""])]) == [[], plan(), []]


def test_an_empty_batch_plans_nothing():
    assert plan_batch([]) == []
