# Pidgey Documentation

This is the index of the consumer-facing guides of Pidgey, for anyone using a Pidgey through its API.
Documentation for working on the Pidgey codebase itself lives in `docs/agents/` and is not listed here.

## Guides

| File | Contents |
| --- | --- |
| [Using The Pidgey API](./guides/pidgey-api/README.md) | Hub of the API guide: prerequisites, official clients and the shortest path to a first message. |
| [Authentication](./guides/pidgey-api/authentication.md) | Obtaining, sending and revoking API tokens. |
| [Sending a message](./guides/pidgey-api/sending-a-message.md) | The request, success answer and size limits of `POST /v1/messages`. |
| [Idempotency](./guides/pidgey-api/idempotency.md) | Retrying a send without delivering it twice, with `Idempotency-Key`. |
| [Errors](./guides/pidgey-api/errors.md) | The error envelope, every status and code, and what to do about each. |
| [Building a client](./guides/pidgey-api/building-a-client.md) | The recommended retry policy, keys, timeouts and secret handling. |
| [Limits and compatibility](./guides/pidgey-api/limits-and-compatibility.md) | Limits to design around, rate limits, CORS and what may change in `/v1`. |
