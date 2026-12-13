# Message mapping and refusals

Turn a batch of Django messages into planned requests, refusing what v1 cannot carry. Pure logic: it makes no requests.

- `src/pidgey_client/django/_mapping.py`:
  - `UnsupportedMessageError(ValueError)`. Its message names the field and the message's index in the batch, never an address or the content.
  - `plan_batch(email_messages) -> list[list[Send]]` (a `Send` being a `NamedTuple` of `to`, `subject`, `text`, `html`). It checks **every** message before returning, so a batch holding one refused message plans nothing. A message with no recipients yields an empty list, which the backend skips.
  - Recipients: `message.recipients()` in the order `to`, `cc`, `bcc`, each converted with `str()`. A `(name, address)` tuple uses its address.
    - Refuse a value containing CR or LF **before** parsing.
    - Parse a string with `email.utils.getaddresses([value])`. It must yield exactly one address that is non-empty and contains `@`; otherwise refuse (this covers comma lists, group syntax and a bare `"jane"`).
    - Drop the display name. Deduplicate with the local part compared exactly and the domain case-insensitively, keeping the first occurrence.
    - Pass IDN or non-ASCII addresses as they are.
  - `subject`: `str(message.subject)`.
  - Body and alternatives: `content_subtype` `plain` → `text`, `html` → `html`, anything else is refused. `alternatives` (unpacked as `(content, mimetype)`, with the type compared case-insensitively without parameters) may hold at most one alternative of the other type, which fills the other field. A second alternative, one of the same type as the body, or any other type is refused. An empty body is sent as `""`.
  - Refuse a non-empty `attachments`, `reply_to` or `extra_headers`. Ignore `from_email` and `encoding`.
- Tests in `tests/unit/django/test_mapping.py`, building real `EmailMessage` / `EmailMultiAlternatives` objects, parametrized over the mapping table:
  - every row, each address form, each refusal, and the error naming the field and index without an address;
  - an html body with a text alternative, and an alternative type with parameters (`text/html; charset=utf-8`);
  - fan-out order and deduplication (`Jane@example.com` and `jane@example.com` stay two; `jane@EXAMPLE.com` and `jane@example.com` are one);
  - lazy strings (`gettext_lazy`) in the subject, body and addresses;
  - a batch with one refused message plans nothing.

Relies on: [django.md > Message mapping](../../../specs/python-client/django.md#message-mapping).

## Files to Change
- `clients/python/src/pidgey_client/django/_mapping.py` — new: `UnsupportedMessageError`, `Send`, `plan_batch`.
- `clients/python/tests/unit/django/test_mapping.py` — new.
