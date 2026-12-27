# Plan: Make the Python client's first release send its version for logging

Issue: [406-make-the-python-client-s-first-release-send-its-version-for-logging.md](../../issues/406-make-the-python-client-s-first-release-send-its-version-for-logging.md)

## Overview
Add pytest tests that fail if the `User-Agent` sent by the Python client, directly or through the Django email backend, stops matching what the server recognizes. No behaviour change.

Spec: [Client version logging](docs/agents/specs/client-version-logging.md)
Spec revision: `sha256:75acf950b1e2b00f4179be2f808524a18b34fc971a7fec08629960601263cf0c`
The spec wins on technical detail; the issue on scope.

See [python.md](python.md) for the full plan.
