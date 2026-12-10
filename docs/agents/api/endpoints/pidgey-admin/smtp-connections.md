# SMTP Connection Endpoints

Shared rules (access, guards, `:id` handling, field rules, operator log) are in
[pidgey-admin.md](../pidgey-admin.md). The meaning of each setting is in
[email/smtp-connections.md](../../../email/smtp-connections.md), the password encryption in
[email/password-encryption.md](../../../email/password-encryption.md); the table in
[organizations/data-model/smtp-connections.md](../../../organizations/data-model/smtp-connections.md).
Errors use [conventions/errors.md](../../conventions/errors.md).

The example responses below are the source of the frontend fixtures under
`frontend/specs/support/fixtures/smtpConnections/`, which copy them byte for byte (see
[frontend/testing.md](../../../frontend/testing.md#api-response-fixtures)); a change to an
example updates its fixture in the same PR. Exception: `integrationId` is not in the fixtures
yet; the integration screens (#321), shipped in the same release, add it.

| Method & path | Success |
| --- | --- |
| `GET /integrations/:integrationId/smtp-connections.json` | `200` |
| `POST /integrations/:integrationId/smtp-connections.json` | `201` |
| `GET /smtp-connections/:id.json` | `200` |
| `PATCH /smtp-connections/:id.json` | `200` |
| `DELETE /smtp-connections/:id.json` | `204` |
| `POST /smtp-connections/:id/activate.json` | `200` |
| `POST /smtp-connections/:id/deactivate.json` | `200` |
| `POST /smtp-connections/:id/test.json` | `201` |

Every connection belongs to one [integration](integrations.md), and to the organization of
that integration. Connections are listed and created inside an integration, then addressed by
their own id (shallow nesting). There is no organization-wide list or create:
`GET` and `POST /smtp-connections.json` answer the unknown-route `404`.

An unknown id, an id out of range, or another organization's connection answers
`404 NOT_FOUND` — `SMTP connection not found` on every `:id` route; the same cases of
`:integrationId` answer `404 NOT_FOUND` — `Integration not found` (see
[path id parameters](../pidgey-admin.md#id-path-parameter)).

## SMTP connection item

Example (fixture `item.json` wraps it as `{ "smtpConnection": <item> }`, the read answer):

```json
{
  "id": 12,
  "integrationId": 3,
  "name": "Mailpit",
  "host": "mailpit",
  "port": 1025,
  "encryption": "none",
  "username": null,
  "hasPassword": false,
  "fromAddress": "noreply@example.com",
  "active": true,
  "createdAt": "2026-10-17T12:00:00.000Z",
  "updatedAt": "2026-10-20T09:30:00.000Z"
}
```

| Field | Content |
| --- | --- |
| `id` | `smtp_connections.id`. |
| `integrationId` | The integration holding the connection. Read-only: a connection never moves to another integration. |
| `name`, `host`, `port`, `encryption` | Stored values. |
| `username` | Stored SMTP username, or `null` when none is set. |
| `hasPassword` | `true` when a password is stored (`password IS NOT NULL`), otherwise `false`. It stays `true` when the stored password cannot be decrypted (list and show never decrypt). |
| `fromAddress` | `smtp_connections.from_address`. |
| `active` | Whether this is the active connection **of its integration**. |
| `createdAt`, `updatedAt` | ISO 8601 UTC with milliseconds. |

- **`password` is write-only:** it is never returned, in any response (item, list, error or
  test email), and never logged. `hasPassword` is the only hint that one is stored.
- The stored password is encrypted at rest, as defined in
  [email/password-encryption.md](../../../email/password-encryption.md).
- `organizationId` is not exposed: it is always the caller's organization.

## Field rules

Used by create and update. Strings are trimmed before validation, except `password`, which is
**never trimmed**.

| Field | Rules |
| --- | --- |
| `name` | **required**; string, not empty, max 255 characters |
| `host` | **required**; string, not empty, max 255 characters; an ASCII hostname or an IP literal (IPv4, or IPv6 in brackets or bare); no whitespace or control characters. A hostname is LDH labels (letters, digits, hyphen; 1–63 characters each, no leading or trailing hyphen) separated by dots, at most 253 characters in total; an IDN must be entered in punycode (`smtp.xn--exmple-cua.de`), a Unicode host is rejected (no conversion). Also rejected: a trailing dot (`smtp.example.com.`), an IPv6 zone id (`fe80::1%eth0`), and a dotted all-numeric value that is not a valid IPv4 (`999.1.1.1`). A bare IPv6 literal is stored as given and bracketed when the connect target is built. `host` is the connect target and the TLS peer name, never the `EHLO` argument |
| `port` | **required**; integer (a JSON integer only: a float, even with no fraction such as `587.0`, a string or a boolean is rejected), 1–65535 |
| `encryption` | **required**; one of `none`, `tls`, `ssl` |
| `username` | optional; string, max 255 characters, no control characters |
| `password` | optional; string, max 255 characters, no CR, LF or NUL |
| `fromAddress` | **required**; valid email address, max 255 characters, no CR or LF, no other control characters (on create and update). The email check alone is not enough: a quoted local part may carry control characters such as NUL, U+0001 or VT, which would otherwise reach `MAIL FROM:` and the `From:` header. CR or LF gets `fromAddress must not contain line breaks`; any other control character gets `fromAddress must not contain control characters` |

- **Header injection:** `host` is the connect target and TLS peer name, `fromAddress` ends
  up in SMTP commands and headers (`MAIL FROM`, `From:`, the `Message-ID` domain), and
  `username` / `password` in the `AUTH` exchange; the character rules above (and the LDH
  rule of `host`) exist so no value can inject an extra command or header line. The `EHLO`
  argument is the client's name, never `host` (see
  [email/send-flow.md](../../../email/send-flow.md#ehlo)).
- **Credential pairing:** `username` and `password` are **both set or both empty**. The rule
  is checked on the **resulting state** (on update, after the request is merged with the
  stored row); otherwise `400 VALIDATION_FAILED` —
  `username and password must be both set or both empty`.
- **Credentials require encryption:** credentials are only allowed with `encryption` `tls`
  or `ssl`, checked on the **resulting state** as well; otherwise `400 VALIDATION_FAILED` —
  `username and password require encryption tls or ssl` (a password is never sent in clear
  text, see [email/smtp-connections.md](../../../email/smtp-connections.md#authentication)).
- **Credential redirection (update only):** when the **merged state** has credentials and
  the request changes `host`, `port` or `encryption`, the same request must carry a
  non-empty `password` or clear both credentials; otherwise `400 VALIDATION_FAILED` —
  `password must be sent again when host, port or encryption changes`. This keeps a stored
  password from being sent to a server it was not entered for. Changing `name`,
  `fromAddress` or `username` alone does not require it. Create always receives the
  password with the settings, so the rule does not apply there.
- **What counts as a change (update only):** a field is unchanged only when its trimmed
  value is **identical** to the stored one (exact, case-sensitive comparison). So
  `SMTP.example.com` against a stored `smtp.example.com` is a change of `host` and triggers
  credential redirection. A present, non-empty `password` is always a change.
- **Port / encryption pairs** are not validated: an unusual pair (e.g. `ssl` on 587) is
  accepted and fails at send time with a hint (see
  [email/failures.md](../../../email/failures.md#port--encryption-hints)).
- An empty string (`""`) for `username` or `password` means "no value" (stored as `NULL`).
- Messages follow the shared templates of
  [conventions/validation.md](../../conventions/validation.md#message-templates), e.g.
  `port must be an integer`, `port must be between 1 and 65535`,
  `host must be a hostname or an IP address`, `username must not contain control characters`,
  `fromAddress must not contain line breaks`, `fromAddress must not contain control characters`.
  The cross-field rules above (credential pairing, credentials require encryption,
  credential redirection) and the test-email `to` rule have their own fixed messages.

Example `400` (fixture `validationFailed.json`), one entry per failed rule:

```json
{
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "port must be between 1 and 65535; username and password require encryption tls or ssl",
    "details": [
      "port must be between 1 and 65535",
      "username and password require encryption tls or ssl"
    ]
  },
  "statusCode": 400,
  "timestamp": "2026-10-25T12:00:00.000Z"
}
```

## `GET /integrations/:integrationId/smtp-connections.json`

Lists the connections of one integration, ordered by `id` ascending, not paginated.

Success: **`200`**, `{ "smtpConnections": [<SMTP connection item>, …] }` (an empty array when
the integration has none). An unknown or other-organization `:integrationId` answers
`404 NOT_FOUND` — `Integration not found`.

Example (fixture `list.json`), with the active connection `12` and an inactive one with
credentials:

```json
{
  "smtpConnections": [
    {
      "id": 12,
      "integrationId": 3,
      "name": "Mailpit",
      "host": "mailpit",
      "port": 1025,
      "encryption": "none",
      "username": null,
      "hasPassword": false,
      "fromAddress": "noreply@example.com",
      "active": true,
      "createdAt": "2026-10-17T12:00:00.000Z",
      "updatedAt": "2026-10-20T09:30:00.000Z"
    },
    {
      "id": 13,
      "integrationId": 3,
      "name": "Office relay",
      "host": "smtp.example.com",
      "port": 587,
      "encryption": "tls",
      "username": "relay-user",
      "hasPassword": true,
      "fromAddress": "noreply@example.com",
      "active": false,
      "createdAt": "2026-10-18T08:15:00.000Z",
      "updatedAt": "2026-10-18T08:15:00.000Z"
    }
  ]
}
```

## `POST /integrations/:integrationId/smtp-connections.json`

Creates a connection inside the integration.

Request:

```json
{
  "name": "Office relay",
  "host": "smtp.example.com",
  "port": 587,
  "encryption": "tls",
  "username": "relay-user",
  "password": "s3cret",
  "fromAddress": "noreply@example.com"
}
```

- Field rules as above; `username` and `password` absent, `null` or `""` mean "no
  authentication".
- `active` and `integrationId` are **not accepted** (dropped like any unknown field): the
  integration is the one in the path, and a new connection always starts **inactive**, even
  when it is the integration's first. It becomes active only through
  [activate](#post-smtp-connectionsidactivatejson).
- A **disabled** integration accepts new connections.
- The create's transaction first locks the integration row `FOR SHARE`, so the integration
  cannot be deleted while the create runs. An unknown, foreign or just deleted integration
  answers `404 NOT_FOUND` — `Integration not found`, before the field rules are checked.
- **Ordering**, in the create's transaction: `INSERT` the row with `password = NULL`, read
  the new id (`lastInsertId`), encrypt the password with the associated data built from the
  organization id (the integration's) and that id, then store the ciphertext
  (see [email/password-encryption.md](../../../email/password-encryption.md#write-path)). Any
  failure rolls the whole create back; a row without its password is never visible. Without
  credentials the encrypt/update step is skipped.
- An encryption failure answers `500 INTERNAL_ERROR` (the real error is logged without any
  password data).

Success: **`201`**, `{ "smtpConnection": <SMTP connection item> }`. One operator log line
(`smtp-connection-create`, the new id).

## `GET /smtp-connections/:id.json`

Reads one connection.

Success: **`200`**, `{ "smtpConnection": <SMTP connection item> }`.

## `PATCH /smtp-connections/:id.json`

Updates one connection.

Request (any subset of the fields):

```json
{ "port": 465, "encryption": "ssl", "password": "n3w-s3cret" }
```

- A field **absent or `null`** is unchanged.
- `""` **clears** `username` / `password` (stored as `NULL`); clearing both removes
  authentication.
- Required fields (`name`, `host`, `port`, `encryption`, `fromAddress`) cannot be cleared:
  `""` (or a whitespace-only string) is `400 VALIDATION_FAILED`.
- `active` and `integrationId` are dropped: activation only goes through
  [activate](#post-smtp-connectionsidactivatejson), and a connection never moves.
- The credential pairing rule is checked on the merged state, so sending only `password` on a
  connection that has a `username` is allowed (it rotates the password).
- The [credential redirection](#field-rules) rule: changing `host`, `port` or `encryption`
  on a connection that keeps credentials requires a non-empty `password` in the same request
  (or clearing both credentials); otherwise `400 VALIDATION_FAILED` —
  `password must be sent again when host, port or encryption changes`. A value identical to
  the stored one is not a change, so re-sending the same `host` does not trigger it.
- **Concurrency:** the update runs in one transaction that locks the integration row
  `FOR SHARE` and then the connection row `FOR UPDATE`, then reads, merges, validates and
  writes it. The shared integration lock makes it wait for an activation, deactivation or
  integration deletion in progress. It **never writes `active`**, so it cannot overwrite a
  concurrent activation or deactivation. Two concurrent updates of the same connection are
  serialized; each validates the state left by the previous one.
- Changes apply to the next send; changing the active connection keeps it active.
- A new `password` is encrypted with a fresh nonce and the current key; without one, the
  stored bytes are kept as is (no re-encryption), even when `username`, `host` or `port`
  change (see [email/password-encryption.md](../../../email/password-encryption.md#write-path)).
  An encryption failure rolls the update back and answers `500 INTERNAL_ERROR`.

Success: **`200`**, `{ "smtpConnection": <SMTP connection item> }`, reloaded after the update.

- A value identical to the stored one is not a change. A present, non-empty `password` is
  always a change (it is not compared with the stored one).
- When at least one field changed, one operator log line (`smtp-connection-update`, the id,
  the **names** of the changed fields, e.g. `host`, `password`). With no change (including an
  empty body), the answer is `200` with the unchanged item and no log line.

## `DELETE /smtp-connections/:id.json`

Deletes one connection (**hard delete**: the row is removed).

Success: **`204`**, no body. One operator log line (`smtp-connection-delete`, the id).

- Deleting the **active** connection is allowed. Its integration then has no active
  connection and is no longer a candidate for sending until another one is activated; other
  integrations are not affected. A token with no other candidate gets
  `409 NO_SMTP_CONNECTION` ([sending.md](../sending.md#connection-resolution)).
- The delete runs in one transaction, with the same lock order as the update (integration
  `FOR SHARE`, then the connection).

## `POST /smtp-connections/:id/activate.json`

Makes the connection the **only active connection of its integration**. No body (any body is
ignored).

Steps, in **one transaction**:

1. find the target connection of the organization; unknown → `404`;
2. lock its **integration** row `FOR UPDATE`;
3. lock the target connection row; deleted meanwhile → `404`;
4. set `active = false` on every other connection of the **same integration**;
5. set `active = true` on the target;
6. commit.

Success: **`200`**, `{ "smtpConnection": <SMTP connection item> }` (with `active: true`). One
operator log line (`smtp-connection-activate`, the id).

- Activating the already active connection answers `200` again (idempotent).
- Connections of other integrations are never touched, so an organization can have one active
  connection in each of its integrations.
- Allowed on a disabled integration, which stays disabled.
- The integration lock serializes concurrent activations: after two concurrent calls on
  different connections of one integration, exactly one of them is active.
- The database also enforces at most one active connection per integration (a unique index,
  defense in depth, see
  [organizations/data-model/smtp-connections.md](../../../organizations/data-model/smtp-connections.md#at-most-one-active-connection));
  since step 4 runs before step 5, the index is never hit in normal operation.
- An integration can have no active connection again through
  [deactivate](#post-smtp-connectionsiddeactivatejson) or by deleting the active connection.

## `POST /smtp-connections/:id/deactivate.json`

Makes the connection inactive. No body (any body is ignored).

Steps, in **one transaction**:

1. find the target connection of the organization; unknown → `404`;
2. lock its **integration** row `FOR UPDATE`;
3. lock the target connection row; deleted meanwhile → `404`;
4. set `active = false` on the target;
5. commit.

Success: **`200`**, `{ "smtpConnection": <SMTP connection item> }` (with `active: false`). One
operator log line (`smtp-connection-deactivate`, the id).

- **Idempotent:** deactivating an inactive connection answers `200` again.
- Deactivating the active connection leaves its integration with **no active connection**: it
  is no longer a candidate for sending until another one is activated. A token with no other
  candidate gets `409 NO_SMTP_CONNECTION` ([sending.md](../sending.md#connection-resolution)).
- The integration lock serializes it with activate: after a concurrent activate and
  deactivate, at most one connection of the integration is active.
- Other connections are never changed.

## `POST /smtp-connections/:id/test.json`

Sends a fixed test email through the connection, so its settings can be checked.

Request:

```json
{ "to": "bob@example.com" }
```

| Field | Rules |
| --- | --- |
| `to` | optional; valid email address (after trimming), at most 255 characters, no CR or LF; must be the `users.email` of a user of the caller's organization, otherwise `400 VALIDATION_FAILED` — `to must be the email of a user of the organization`. Trimmed; `""` or whitespace only answers `400 VALIDATION_FAILED` — `to should not be empty` (no fallback to the caller's email). Only absent or `null` → the caller's own `users.email`. The organization-user rule matches `approved` users only, case-insensitively; `pending` and `denied` users get the same message. The email is sent to the stored `users.email`, never to the typed value |

The recipient restriction keeps the test email from being used to send mail to arbitrary
addresses.

Content (fixed, no caller-supplied content):

- subject: `Pidgey test email`;
- text body: `This is a test email sent by Pidgey to check an SMTP connection.`;
- no HTML part; the `From:` header and envelope sender are the connection's `fromAddress`,
  as for any send ([email/message-scope.md](../../../email/message-scope.md)).

Order of checks (after the [guards](../pidgey-admin.md#guards)):

1. validate `to` (format, then the organization-user rule) → `400 VALIDATION_FAILED`;
2. look up the connection in the organization → `404 NOT_FOUND`;
3. the [test-email limit](#test-email-limit) → `429 TOO_MANY_REQUESTS`;
4. the send-time checks and the send of the
   [send flow](../../../email/send-flow.md#send-time-checks).

### Test-email limit

The production host has no proxy-level rate limiting, so the test email limits itself,
**per organization**, with one row per organization in
[`smtp_test_limits`](../../../organizations/data-model/smtp-test-limits.md):

- **Fixed window:** at most `SMTP_TEST_MAX_ATTEMPTS` attempts (default `10`) per window of
  `SMTP_TEST_WINDOW` seconds (default `3600`), see
  [architecture/configuration.md](../../../architecture/configuration.md#smtp-transport).
  The window starts with the first attempt after the previous window ended. Every attempt
  that passed validation and the lookup and was not refused by the limit **counts, whatever
  its outcome** (sent, `409`, or any `SMTP_*` failure). When the count is reached, the
  answer is `429 TOO_MANY_REQUESTS` — `Too many test emails; try again later`, with
  `Retry-After` set to the seconds until the window ends.
- **Lease (one test in flight):** at most one test email runs at a time per organization,
  so slow servers cannot hold every worker. While a lease is held (`busy_until > now`), the
  answer is `429 TOO_MANY_REQUESTS` — `A test email is already in progress`, with
  `Retry-After` set to the seconds until `busy_until`.
- **Steps:**
  1. in a **short transaction**, upsert and lock the organization's `smtp_test_limits` row
     (`SELECT … FOR UPDATE`);
  2. lease held → `429` (lease); window ended → start a new window (`window_start = now`,
     count `0`); count reached → `429` (window);
  3. otherwise increment the count and take the lease,
     `busy_until = now + SMTP_TOTAL_TIMEOUT + 5` seconds; commit;
  4. run the send-time checks and the send, with **no database lock held**;
  5. clear the lease (`busy_until = NULL`) after the send, whatever its outcome.
- A worker that dies during the send leaves the lease in place; it expires on its own at
  `busy_until`.
- A refused attempt (`429`) does not count and does not change the row.
- `Retry-After` is a whole number of seconds, rounded up, at least `1`.

Example `429` (fixture `tooManyRequests.json`). `Retry-After` is an HTTP response header, not
part of the body:

```json
{
  "error": {
    "code": "TOO_MANY_REQUESTS",
    "message": "Too many test emails; try again later"
  },
  "statusCode": 429,
  "timestamp": "2026-10-25T12:00:00.000Z"
}
```

Behavior:

- **Synchronous**, through the same send flow as `POST /v1/messages`
  ([email/send-flow.md](../../../email/send-flow.md), steps 5–8: connect, encryption, `AUTH`
  when credentials exist, `MAIL FROM` / `RCPT TO` / `DATA`, `QUIT`, log), with the same
  timeouts and TLS rules.
- It uses the **given** connection, **active or not**, whatever its integration's `enabled`
  flag, so a connection can be tested before it is activated. It needs no API token or token
  link. It never changes `active` or any other data.
- **Snapshot:** the connection row is read once, at the start of the request, and the whole
  send uses that snapshot. An update, deactivation or deletion of the row during the send
  does not affect it: the send goes on with the settings read, the outcome is still
  answered, and the operator log line carries the connection id without re-checking the
  row.
- The send-flow log line identifies the acting user instead of a token.
- When credentials are stored with `encryption: none` (a row stored before the
  credentials-require-encryption rule), the answer is `409 SMTP_INSECURE_CREDENTIALS` —
  `The SMTP connection has credentials but no encryption; set encryption to tls or ssl`,
  before the password is decrypted; the SMTP server is **never contacted** (see
  [email/send-flow.md](../../../email/send-flow.md#send-time-checks)).
- The `host` is resolved once and checked against the
  [host policy](../../../email/smtp-connections.md#host-policy): when
  `SMTP_ALLOW_PRIVATE_HOSTS` is `false` and any resolved address (or the IP literal) is in a
  denied range, the answer is `409 SMTP_HOST_NOT_ALLOWED` —
  `The SMTP host resolves to an address that is not allowed`, before the password is
  decrypted; the SMTP server is **never contacted** (see
  [email/send-flow.md](../../../email/send-flow.md#host-check)). Otherwise the transport
  connects to the checked IP.
- When credentials are stored, the password is decrypted before connecting. If it cannot be
  decrypted (wrong or removed key, corrupt bytes, associated-data mismatch, malformed bytes,
  unknown key id), the answer is `409 SMTP_PASSWORD_UNREADABLE` —
  `The stored SMTP password could not be decrypted; set it again`, and the SMTP server is
  **never contacted** (see
  [email/password-encryption.md](../../../email/password-encryption.md#read-path)). Recovery:
  `PATCH` a new `password`, or clear both credentials.

Success: **`201`**, the same shape as the `POST /v1/messages` success body (fixture
`testSent.json`):

```json
{
  "status": "sent",
  "smtp": {
    "code": 250,
    "message": "OK: queued as 1a2b3c"
  }
}
```

Failure: the `SMTP_*` codes, statuses and `error.smtp` rules of
[email/failures.md](../../../email/failures.md). Surfacing them is allowed because the caller
is authenticated (see
[conventions/errors.md](../../conventions/errors.md#smtp-send-failures)).
`NO_SMTP_CONNECTION` **never** applies: the connection is the one in the path.

Example SMTP failure (fixture `smtpFailure.json`), with the server reply in `error.smtp`:

```json
{
  "error": {
    "code": "SMTP_AUTH_FAILED",
    "message": "The SMTP server rejected the credentials",
    "smtp": {
      "code": 535,
      "message": "5.7.8 Authentication credentials invalid"
    }
  },
  "statusCode": 502,
  "timestamp": "2026-10-25T12:00:00.000Z"
}
```

Example send-time check failure (fixture `sendTimeFailure.json`), answered before the SMTP
server is contacted, so without `error.smtp`:

```json
{
  "error": {
    "code": "SMTP_INSECURE_CREDENTIALS",
    "message": "The SMTP connection has credentials but no encryption; set encryption to tls or ssl"
  },
  "statusCode": 409,
  "timestamp": "2026-10-25T12:00:00.000Z"
}
```

One operator log line per attempt that reached the send (`smtp-connection-test`, the id and
the outcome: `sent` or the `SMTP_*` code), never the password and never the recipient's
address beyond what the send flow already logs.

| Case | Answer |
| --- | --- |
| Invalid `to` | `400 VALIDATION_FAILED` |
| `to` is not the email of a user of the organization | `400 VALIDATION_FAILED` — `to must be the email of a user of the organization` |
| Unknown or foreign connection | `404 NOT_FOUND` — `SMTP connection not found` |
| Window limit reached | `429 TOO_MANY_REQUESTS` — `Too many test emails; try again later`, `Retry-After` |
| Another test email of the organization in progress | `429 TOO_MANY_REQUESTS` — `A test email is already in progress`, `Retry-After` |
| Stored credentials with `encryption: none` | `409 SMTP_INSECURE_CREDENTIALS` — `The SMTP connection has credentials but no encryption; set encryption to tls or ssl` |
| Host resolves to a denied address (`SMTP_ALLOW_PRIVATE_HOSTS=false`) | `409 SMTP_HOST_NOT_ALLOWED` — `The SMTP host resolves to an address that is not allowed` |
| Stored password cannot be decrypted | `409 SMTP_PASSWORD_UNREADABLE` — `The stored SMTP password could not be decrypted; set it again` |
| Connect, TLS, auth, rejection, temporary failure, invalid reply (`SMTP_PROTOCOL_ERROR`), timeout | `502` / `503` / `504` with the `SMTP_*` code, its fixed message and, when available, `error.smtp` |
| Sent | `201 { "status": "sent", "smtp": … }` |

## Errors summary

| Case | Answer |
| --- | --- |
| Cross-site `POST` / `PATCH` / `DELETE` | `403 FORBIDDEN` — `Cross-site request rejected` |
| Not authenticated, or user not `approved` | gate's `401` |
| Malformed `:id` | `400 BAD_REQUEST` — `Validation failed (numeric string is expected)` |
| Validation failure | `400 VALIDATION_FAILED` |
| Unknown, out of range or foreign `:id` | `404 NOT_FOUND` — `SMTP connection not found` |
| Unknown, out of range or foreign `:integrationId` | `404 NOT_FOUND` — `Integration not found` |
| Test-email limit (window or lease, test email only) | `429 TOO_MANY_REQUESTS`, with `Retry-After`, see [Test-email limit](#test-email-limit) |
| Stored credentials with `encryption: none` (test email only) | `409 SMTP_INSECURE_CREDENTIALS`, see [email/failures.md](../../../email/failures.md) |
| Host resolves to a denied address (test email only) | `409 SMTP_HOST_NOT_ALLOWED`, see [email/failures.md](../../../email/failures.md) |
| Stored password cannot be decrypted (test email only) | `409 SMTP_PASSWORD_UNREADABLE`, see [email/failures.md](../../../email/failures.md) |
| SMTP failure (test email only) | `502` / `503` / `504`, see [email/failures.md](../../../email/failures.md) |

Example `404` (fixture `notFound.json`):

```json
{
  "error": {
    "code": "NOT_FOUND",
    "message": "SMTP connection not found"
  },
  "statusCode": 404,
  "timestamp": "2026-10-25T12:00:00.000Z"
}
```

## Known limitations

- **Server-side request forgery:** a user chooses the SMTP `host` and `port`. Internal
  addresses (loopback, private, link-local including the metadata address, shared address
  space, unspecified, multicast, reserved) are refused at send time by default with
  `409 SMTP_HOST_NOT_ALLOWED`, and the transport connects to the checked IP, so DNS
  rebinding cannot bypass the check (see
  [email/smtp-connections.md](../../../email/smtp-connections.md#host-policy)). Ports are not
  restricted, so the test email's error categories (`SMTP_CONNECTION_FAILED`,
  `SMTP_TIMEOUT`, `SMTP_TLS_FAILED`…) remain a reachability oracle for **public** hosts and
  ports — and for every host when `SMTP_ALLOW_PRIVATE_HOSTS` is `true` (development, test,
  or a self-hosted setup with an internal relay). Accepted in v1.
- **Credential redirection** is closed by the [field rule](#field-rules): a `PATCH` changing
  `host`, `port` or `encryption` on a connection that keeps credentials must re-send the
  password, so a hijacked session cannot point the stored password at another server. A
  caller who knows the password (or sets a new one) can still choose any server for it;
  every user of the organization has equal access.
- **Slow servers:** the test email is synchronous; a slow SMTP server holds the request up to
  the send-flow timeouts, at most `SMTP_TOTAL_TIMEOUT` (see
  [email/send-flow.md](../../../email/send-flow.md#timeouts)).
- **Rows stored before the current rules** are not migrated. A row with credentials and
  `encryption: none` answers `409 SMTP_INSECURE_CREDENTIALS` on the test email; a row with
  a non-LDH `host` fails naturally at connect time (`SMTP_CONNECTION_FAILED`). Validation
  runs on the merged state, so any `PATCH` of such a row fails with `400` until
  `encryption` / `host` is fixed; list, show, activate and delete keep working.
- **Test-email limit is per organization:** one organization's users share its window and
  its lease, so one user can use up the organization's attempts for the window. There is no
  per-user or per-IP limit, and the other endpoints have no rate limit (tracked in
  [api/pending.md](../../pending.md)).
- The window is **fixed**, so up to twice `SMTP_TEST_MAX_ATTEMPTS` attempts can happen
  around a window boundary.
- Lists are not paginated.

## Edge cases

- `PATCH` clearing `username` (`""`) while a password stays stored, or the reverse → `400`
  (pairing on the merged state).
- `PATCH` with only `password` on a connection that has a `username` → allowed (password
  rotation); the log line lists `password`.
- `POST` with only `username` (or only `password`) → `400`.
- `POST` with `active: true` → dropped; the connection is created inactive.
- `port` as a string (`"587"`), a float (`587.5`, or `587.0` with no fraction), a boolean,
  `0` or `65536` → `400`; the wrong-type cases get only `port must be an integer`.
- `host` with a space, a CR/LF or another control character → `400`; `fromAddress` with
  CR/LF → `400` — `fromAddress must not contain line breaks`.
- `fromAddress` with a quoted local part containing U+0001 (`"a\u0001b"@example.com`, which
  passes a plain email check), or another control character such as NUL or VT, on `POST`
  or `PATCH` → `400 VALIDATION_FAILED` — `fromAddress must not contain control characters`.
- Unicode `host` (`smtp.exämple.de`), a label over 63 characters, a label with a leading or
  trailing hyphen, or a hostname over 253 characters → `400` —
  `host must be a hostname or an IP address`; the punycode form is accepted.
- `host` with a trailing dot (`smtp.example.com.`), an IPv6 zone id (`fe80::1%eth0`) or a
  dotted all-numeric value that is not a valid IPv4 (`999.1.1.1`) → `400` —
  `host must be a hostname or an IP address`.
- `POST` with credentials and `encryption: none` → `400` —
  `username and password require encryption tls or ssl`; `PATCH` setting
  `encryption: none` on a connection with credentials, or adding credentials to a `none`
  connection → the same `400`.
- `ssl` on port 587, or `tls` on 465 → accepted (no pair validation).
- Two concurrent `activate` calls on different connections of one integration → serialized by
  the integration lock; exactly one ends active.
- Concurrent `activate` calls in two integrations → independent; both end active.
- Deleting the active connection → its integration has none; `POST /v1/messages` answers `409`
  when the token has no other candidate.
- `PATCH` changing `host` (or `port`, or `encryption`) on a connection with credentials,
  without `password` → `400` —
  `password must be sent again when host, port or encryption changes`; the same `PATCH`
  with a new `password`, or clearing both `username` and `password` → allowed.
- `PATCH` changing only `name`, `fromAddress` or `username` (with the password kept) on a
  connection with credentials → allowed, no `password` needed.
- `PATCH` changing `host` on a connection without credentials → allowed.
- `PATCH` sending the stored `host` value unchanged → not a change; no `password` needed.
- `PATCH` sending the stored `host` with a different case (`SMTP.example.com` for a stored
  `smtp.example.com`) on a connection with credentials, without `password` → `400` —
  `password must be sent again when host, port or encryption changes` (case-sensitive
  comparison).
- Deactivating the active connection → `200` with `active: false`; its integration has no
  active connection; deactivating it again → `200` (idempotent).
- Concurrent `activate` and `deactivate` in one integration → serialized by the integration
  lock.
- Creating a connection in an integration being deleted → either it is created first and
  removed with the integration, or the create answers `404` — `Integration not found`.
- `PATCH` during a concurrent `activate` → the `PATCH` never writes `active`, so the
  activation stands.
- Two concurrent `PATCH` calls on the same connection → serialized by the row lock.
- Test email while the connection is updated or deleted → the send uses the snapshot read at
  its start; the outcome is answered and logged with the connection id.
- Test email on an inactive connection → allowed; on another organization's → `404`.
- Test email with no body → sent to the caller's own email.
- Test email with `to` containing CR/LF → `400 VALIDATION_FAILED`.
- Test email with `to` set to an address that is not a user of the organization (including
  a user of another organization) → `400` —
  `to must be the email of a user of the organization`; to another user of the
  organization → allowed.
- The `SMTP_TEST_MAX_ATTEMPTS + 1`-th test email within one window → `429` —
  `Too many test emails; try again later`, `Retry-After` until the window ends; after the
  window ends → allowed again.
- Failed attempts (`409`, `502`…) count towards the window; `400`, `404` and `429` answers
  do not.
- Two concurrent test emails of the same organization (on the same or different
  connections) → one is sent, the other answers `429` —
  `A test email is already in progress`.
- A lease left by a crashed worker → `429` until `busy_until`, then allowed.
- Test email on a connection whose `host` is `127.0.0.1`, `169.254.169.254`, `::1`,
  `::ffff:10.0.0.1`, or a hostname with one public and one private address, with
  `SMTP_ALLOW_PRIVATE_HOSTS=false` → `409 SMTP_HOST_NOT_ALLOWED`, server never contacted;
  the same with the setting `true` → the send is attempted.
- Test email on a host that cannot be resolved → `SMTP_CONNECTION_FAILED`.

## Testable rules

The implementation must cover at least:

- every endpoint's success code and body shape; `password` never present in any response;
  `hasPassword` reflecting the stored state;
- the gate's `401` for anonymous calls, before `:id` parsing and validation; no admin check;
- organization isolation: `404` on every `:id` route for another organization's connection,
  and on the nested list and create for another organization's integration;
- the nested list and create are limited to one integration; `GET` and
  `POST /smtp-connections.json` are `404`;
- the field rules, including the credential pairing and the credentials-require-encryption
  rule on the merged state, the `host` LDH rule and the header-injection character rules;
- a created connection is always inactive; `active` and `integrationId` in a body are ignored;
- activate atomicity: at most one active connection per integration after concurrent
  activations; activate is idempotent and changes only connections of the same integration;
- deactivate sets `active = false` on the target only, answers `200` with the item, is
  idempotent, `404` on another organization's connection, and logs
  `smtp-connection-deactivate`;
- credential redirection: a `PATCH` changing `host`, `port` or `encryption` on a connection
  with credentials is `400` without a non-empty `password` (or clearing both), with the exact
  message; changing `name`, `fromAddress` or `username` alone is not;
- `PATCH` locks the connection row and never writes `active`: a concurrent activation is not
  overwritten;
- test email uses the snapshot read at its start: a concurrent update or delete does not
  change the send, and the answer and log line are still produced;
- delete of the active connection leaves its integration with none, and a token with no other
  candidate then gets `409 NO_SMTP_CONNECTION`;
- test email through Mailpit (success, `201`) and failure codes (unreachable host, wrong
  credentials); on an inactive connection; never `NO_SMTP_CONNECTION`;
- create ordering: the stored password decrypts with the new row's associated data, and a
  failure during encryption leaves no row;
- update without `password` keeps the stored bytes; with one, they change;
- test email on a stored row with credentials and `encryption: none` →
  `409 SMTP_INSECURE_CREDENTIALS`, the SMTP server never contacted;
- test email on a host resolving to a denied address with `SMTP_ALLOW_PRIVATE_HOSTS=false` →
  `409 SMTP_HOST_NOT_ALLOWED`, the SMTP server never contacted; the host resolved once and
  the connection made to the checked IP;
- test email with an undecryptable stored password → `409 SMTP_PASSWORD_UNREADABLE`, the SMTP
  server never contacted, `hasPassword` still `true`;
- the test-email recipient restriction, with the exact message;
- the test-email window (count, reset, `Retry-After`) and lease (one in flight per
  organization, cleared after the send, expiring on its own), both `429 TOO_MANY_REQUESTS`
  with the exact messages; no database lock held during the send (driven with
  `Pidgey\Infra\Clock`);
- operator log lines for every state change and test, with field names only and no secrets.

## Pending decisions

None. The general API rate limits and pagination stay in
[api/pending.md](../../pending.md).
