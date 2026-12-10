# Update the OpenAPI document's 409 wording

In `source/openapi/v1.json`, on the `409` response of `POST /v1/messages`:

- description: `NO_SMTP_CONNECTION` `(the organization has no active SMTP connection)` → `(no SMTP connection is available for this API token)`;
- example `message`: `The organization has no active SMTP connection` → `No SMTP connection is available for this API token`.

Change no schema, enum or required list. The `backend_checks` OpenAPI breaking-change check must pass. If `source/tests/unit/OpenApi/V1DocumentTest.php` asserts the old text, update it.

## Files to Change

- `source/openapi/v1.json` — `409` description and example text.
- `source/tests/unit/OpenApi/V1DocumentTest.php` — only if it asserts the old text.
