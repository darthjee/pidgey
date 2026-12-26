# Pidgey Documentation

This is the index of the consumer-facing guides of Pidgey, for anyone using a Pidgey through its API or through the official Node.js or Python library.
Documentation for working on the Pidgey codebase itself is kept apart and is not listed here.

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
| [Using The Pidgey Node.js Client](./guides/pidgey-nodejs/README.md) | Hub of the Node.js library guide: installation, a first send, the exports and TypeScript. |
| [Node.js client: Authentication](./guides/pidgey-nodejs/authentication.md) | The token option, how it is protected and the cleartext transport rule. |
| [Node.js client: Sending a message](./guides/pidgey-nodejs/sending.md) | The `send` call, every option, the result, timeouts, aborts and connections. |
| [Node.js client: Idempotency](./guides/pidgey-nodejs/idempotency.md) | The key the library sends, the `idempotencyKey` option and replayed answers. |
| [Node.js client: Errors](./guides/pidgey-nodejs/errors.md) | The `PidgeyError` fields, the client-local codes, `possiblySent` and retries. |
| [Node.js client: Limits and compatibility](./guides/pidgey-nodejs/limits-and-compatibility.md) | Versioning, supported servers and Node.js releases, and forward compatibility. |
| [Using The Pidgey Python Client](./guides/pidgey-python/README.md) | Hub of the Python library guide: installation, a first send, the exports and typing. |
| [Python client: Authentication](./guides/pidgey-python/authentication.md) | The token option, how it is protected, the cleartext transport rule and TLS. |
| [Python client: Sending a message](./guides/pidgey-python/sending.md) | The `send` call, every option, the result, timeouts, connections and threads. |
| [Python client: Django email backend](./guides/pidgey-python/django.md) | Sending Django's mail through Pidgey: settings, refused messages, failures and logging. |
| [Python client: Idempotency](./guides/pidgey-python/idempotency.md) | The key the library sends, the `idempotency_key` argument and replayed answers. |
| [Python client: Errors](./guides/pidgey-python/errors.md) | The `PidgeyError` fields, the client-local codes, `possibly_sent` and retries. |
| [Python client: Limits and compatibility](./guides/pidgey-python/limits-and-compatibility.md) | Versioning, supported servers, Python and Django releases, and forward compatibility. |
