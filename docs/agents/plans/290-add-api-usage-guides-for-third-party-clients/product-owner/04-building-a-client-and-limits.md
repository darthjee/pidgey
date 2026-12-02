# Building a client and limits

Write the client-author guidance and the design constraints.

- `building-a-client.md` per Semantics item 6, cross-checked line by line against `docs/agents/clients/nodejs.md` "Retry policy" and "Failure classification": one key per logical send reused across retries; decide by `error.code`; the final/retried/ambiguous lists; backoff `min(base * 2^(n-1), 8000)` ms with the official defaults (500 ms, 3 attempts); generous per-attempt timeout (30 s); never follow a 3xx; secret handling; closing `| Scenario | Option |` table (fire-and-forget, must-not-duplicate, must-not-lose). Examples are `bash` + `curl` only (no language-specific skeleton), each with expected output.
- `limits-and-compatibility.md` per Semantics item 7: 1 MiB body, 255-character `subject`, no `text`/`html` cap beyond the body, ASCII-only addresses, single recipient, no `cc`/`bcc`/`reply_to`/`from`/attachments/templates, no rate limit on `/v1` (the only `429` is the SMTP connection test email), no CORS for untrusted origins, `/v1` additive-only and a breaking change requiring `/v2` and a new client major; `GET /v1/openapi.json` public and ignoring credentials (`21-openapi`).

## Files to Change
- `docs/guides/pidgey-api/building-a-client.md` — new.
- `docs/guides/pidgey-api/limits-and-compatibility.md` — new.
