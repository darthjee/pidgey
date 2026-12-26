# Plan: Write the Python client consumer guide

Issue: [361-write-the-python-client-consumer-guide.md](../../issues/361-write-the-python-client-consumer-guide.md)

## Overview
`python` writes a seven-page consumer guide in `docs/guides/pidgey-python/`, modelled on the Node.js guide plus a Django page, and shortens the package README to point at it. `product-owner` and `architect` update the indexes and docs that list it. Docs only.

## Agents involved

- [python](python.md)
- [product-owner](product-owner.md)
- [architect](architect.md)

## Shared contracts

- Guide folder `docs/guides/pidgey-python/`, pages (name — title):
  - `README.md` — "Using The Pidgey Python Client"
  - `authentication.md` — "Authentication"
  - `sending.md` — "Sending A Message"
  - `django.md` — "Django Email Backend"
  - `idempotency.md` — "Idempotency"
  - `errors.md` — "Errors"
  - `limits-and-compatibility.md` — "Limits And Compatibility"
- Minimum version on every page: `pidgey-client` `0.1.0`, Python 3.11 or later.
- `python` writes the pages first. The other agents link only to these paths.
- All changes go in one PR.
