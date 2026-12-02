# Write authentication and sending

`docs/guides/pidgey-nodejs/authentication.md` covers the client side of the token only:

- `token` is required and is sent as `Authorization: Bearer <token>`.
- It is held in private fields, so `console.log(client)` and `JSON.stringify(client)` do not print it.
- A configuration error message never contains it.
- The cleartext rule:
  - `http://` is accepted without opt-in only for a literal loopback host (`localhost`, `127.0.0.0/8`, `[::1]`);
  - any other `http://` needs `allowInsecureHttp: true`, or the constructor throws `CLIENT_CONFIGURATION` — show that error and the fix;
  - `https://` needs nothing.
- Obtaining and revoking a token is a link to `../pidgey-api/authentication.md` and is not copied.

`docs/guides/pidgey-nodejs/sending.md`:

- `send(message, { signal, idempotencyKey })`.
- Only `to`, `subject`, `text` and `html` are sent; any other key is dropped.
- There is no client-side validation (the API validates).
- `text` or `html` is required, and an empty string counts as absent.
- The full options table, with `Required` / `Default` / `Rule` columns, for all seven options. Take the values from `lib/` and `docs/agents/clients/nodejs.md`.
- The success shape, including `replayed`; a `200` without `smtp` resolves unchanged.
- Timeouts:
  - `timeoutMs` is per attempt;
  - with the defaults, the total is about 91.5 s (3 × 30 s plus 0.5 s and 1 s of backoff);
  - `AbortSignal.timeout(ms)` bounds the whole call.
- Aborting:
  - the `AbortController` example;
  - an already-aborted signal rejects with `ABORTED` and `possiblySent: false`, stated separately from an abort mid-flight.
- A closing `## Connections` section:
  - the global `fetch` dispatcher reuses connections;
  - the library manages no pool;
  - undici's `setGlobalDispatcher` tunes it for the whole process.
- Request body rules, size limits and headers are a link to `../pidgey-api/sending-a-message.md`.

## Files to Change
- `docs/guides/pidgey-nodejs/authentication.md` — new part.
- `docs/guides/pidgey-nodejs/sending.md` — new part.
