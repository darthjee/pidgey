# Plan: Send the CLI version in User-Agent and release it

Issue: [409-send-the-cli-version-in-user-agent-and-release-it.md](../../issues/409-send-the-cli-version-in-user-agent-and-release-it.md)

## Overview
The CLI passes `application: 'pidgey-cli/<version>'` to the library and is bumped to `0.3.0`, with its docs and changelog.

Spec: [Client version logging](docs/agents/specs/client-version-logging.md)
Spec revision: `sha256:75acf950b1e2b00f4179be2f808524a18b34fc971a7fec08629960601263cf0c`
The spec wins on technical detail; the issue on scope.

See [cli.md](cli.md) for the full plan.
