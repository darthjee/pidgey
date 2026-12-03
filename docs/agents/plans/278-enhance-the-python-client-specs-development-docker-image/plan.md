# Plan: Enhance the Python client specs: development docker image

Issue: [278-enhance-the-python-client-specs-development-docker-image.md](../../issues/278-enhance-the-python-client-specs-development-docker-image.md)

## Overview

Docs only. Write the decided development environment of the Python client (the stock
`darthjee/django:0.2.0` image, Poetry venv and cache volumes, the `clients_python` compose service,
`clients/scripts/python_checks.sh` and `make clients-python-checks` run by `make tests`) into
`docs/agents/specs/python-client/development.md`, and remove the #278 pending decision from the hub
spec and the cross-references.

See [product-owner.md](product-owner.md) for the full plan.
