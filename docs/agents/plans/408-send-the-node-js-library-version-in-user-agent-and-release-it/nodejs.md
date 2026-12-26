# nodejs Plan: Send the Node.js library version in User-Agent and release it

Main plan: [plan.md](plan.md)

## Shared contracts

- You produce the header `User-Agent: pidgey-client-node/<VERSION>`, or `<application> pidgey-client-node/<VERSION>`, on every attempt.
- `application`: optional string, at most 100 characters, matching ``^[!#$%&'*+\-.^_`|~0-9A-Za-z]+/[!#$%&'*+\-.^_`|~0-9A-Za-z]+$``. `undefined` means absent. Anything else, `null` and non-strings included, throws `CLIENT_CONFIGURATION` (`possiblySent: false`) without echoing the value.
- The package version becomes `0.3.0`.

Spec: [Client version logging](docs/agents/specs/client-version-logging.md)
Spec revision: `sha256:75acf950b1e2b00f4179be2f808524a18b34fc971a7fec08629960601263cf0c`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Header and `application` option, with specs

- In `lib/config.js`, validate `application` (check `typeof` before the pattern, so non-strings are not coerced) and resolve a `userAgent` field from `VERSION`; add it to the `ClientConfig` typedef.
- In `lib/PidgeyClient.js`, send `userAgent` as `User-Agent` in `#attempt`, and document `options.application` in the constructor JSDoc, including that it must not carry secrets or personal data.
- Specs: in `config_spec.js`, update the defaults expectation and cover valid values (including exactly 100 characters) and invalid ones (`null`, a non-string, empty, leading or trailing whitespace, spaces, several products, a comment, no or two `/`, control and non-ASCII characters, 101 characters), and that the message does not echo the value. In `PidgeyClientSend_spec.js`, assert the received header without and with `application`, and on a retried attempt.
- Add `application` to the constructor call of `specs/types/consumer.ts`.

Relies on: [Node.js library](../../specs/client-version-logging.md#nodejs-library), [Testing](../../specs/client-version-logging.md#testing)

### Step 2 — Release `0.3.0` and update the guide

- Run `scripts/bump-version.sh nodejs-client 0.3.0` from the repo root. It updates `package.json`, `VERSION`, the changelog heading and the library entry of `clients/cli/yarn.lock`; commit all four (the lockfile line is the only change outside your folders, made by the script).
- Under `## 0.3.0` in `CHANGELOG.md`, keep the existing `possiblySent` entry (#300) and add the `User-Agent` header and the `application` option.
- In `docs/guides/pidgey-nodejs/`: add `application` to the options table of `sending.md`, noting it needs `0.3.0` or newer and must not carry secrets or personal data, and state that every request identifies the library in `User-Agent`. Add it to the hub's quick reference if options are listed there.

Relies on: [Releases and compatibility](../../specs/client-version-logging.md#releases-and-compatibility)

## Files to Change

- `clients/nodejs/lib/config.js` — validation and `userAgent`
- `clients/nodejs/lib/PidgeyClient.js` — header and JSDoc
- `clients/nodejs/lib/version.js`, `clients/nodejs/package.json`, `clients/cli/yarn.lock` — version bump
- `clients/nodejs/specs/lib/config_spec.js`, `clients/nodejs/specs/lib/PidgeyClientSend_spec.js`, `clients/nodejs/specs/types/consumer.ts` — specs
- `clients/nodejs/CHANGELOG.md` — `0.3.0` entry
- `docs/guides/pidgey-nodejs/sending.md`, `docs/guides/pidgey-nodejs/README.md` — guide

## CI Checks

- `clients/`: `make clients-checks` (CI job: `clients_checks`)
- `clients/`: `make clients-integration` (CI job: `clients_integration`)

## Notes

- No new file under `lib/`, so `pack-files.txt` is unchanged.
- The minor bump follows the spec, although the `0.x` versioning rules would give an additive change a patch.
- Do not push tags. After the merge, the maintainer pushes `pidgey-client-v0.3.0`, which publishes to npm; #409 cannot be released before that.
