# Plan: Implement the Python client Django email backend

Issue: [351-implement-the-python-client-django-email-backend.md](../../issues/351-implement-the-python-client-django-email-backend.md)

## Overview
Add `pidgey_client.django.EmailBackend` behind a new `django` extra (`django>=5.2`), imported lazily. This covers the `PIDGEY_*` settings and their keyword overrides, the message mapping (one request per recipient, refusals checked before anything is sent), `send_messages` counting, `fail_silently` and logging. Each backend builds its own client through one options helper, and `send_messages` closes its kept connections when done (a stopgap until #363 brings the shared cache). Specs: [django.md](../../specs/python-client/django.md), [testing.md > Django test setup](../../specs/python-client/testing.md#django-test-setup).

See [python.md](python.md) for the full plan.
