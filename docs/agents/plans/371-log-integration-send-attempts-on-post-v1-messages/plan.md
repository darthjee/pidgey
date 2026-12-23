# Plan: Log integration send attempts on POST /v1/messages

Issue: [371-log-integration-send-attempts-on-post-v1-messages.md](../issues/371-log-integration-send-attempts-on-post-v1-messages.md)

## Overview

Hook `SendMessageHandler::deliver()` so that, once connection resolution succeeds, it writes one `integration_request_logs` row (via the already-landed `IntegrationRequestLogRepository` from #370) reflecting the send outcome — `sent` or `failed` — without ever letting a logging failure change the HTTP response.

See [backend.md](backend.md) for the full plan.
