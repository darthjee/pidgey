# pidgey-client

The Node.js client for the `/v1` email-delivery API of [Pidgey](https://github.com/darthjee/pidgey).

Requires Node.js 22.12 or later.

```bash
npm install pidgey-client
```

## Usage

ESM only. The token is read from the `PIDGEY_TOKEN` environment variable.

```js
import { PidgeyClient } from 'pidgey-client';

const client = new PidgeyClient({
  token: process.env.PIDGEY_TOKEN,
  baseUrl: 'https://pidgey.example.com',
});

const result = await client.send({ to: 'user@example.com', subject: 'Hello', text: 'Hi!' });
console.log(result);
// { status: 'sent', smtp: { code: 250, message: '2.0.0 Ok: queued as 63gN7HvYTr30B0pMMevq7d' }, replayed: false }
```

A failed `send` rejects with a `PidgeyError`.

## Guide

Options, authentication, sending, idempotency, errors and retries, TypeScript and limits are
covered by the [usage guide](https://github.com/darthjee/pidgey/blob/main/docs/guides/pidgey-nodejs/README.md).

## Repository

<https://github.com/darthjee/pidgey> (the package lives in `clients/nodejs/`).

## License

MIT
