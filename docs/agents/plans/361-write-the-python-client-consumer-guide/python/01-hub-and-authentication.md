# Hub and authentication

Follow the page shape of `docs/guides/pidgey-nodejs/`: minimum version, short introduction, prerequisites, quick start, sections, quick reference, limitations.

- Hub: table of contents, installation (with `pip install "pidgey-client[django]"`), a first send with its expected output, quick reference of options and exports, a short typing note (`py.typed`), limitations, and a "scenario to read" table. No `application` option exists; the library sends `User-Agent: pidgey-client-python/<version>`.
- Authentication: the `token` option (length, visible ASCII, stripping), `repr()`, redaction, no pickle or copy, cleartext rule and `allow_insecure_http`, TLS with `SSL_CERT_FILE` / `SSL_CERT_DIR`, no redirects, no proxies. Obtaining and revoking a token links to `../pidgey-api/authentication.md`.

## Files to Change
- `docs/guides/pidgey-python/README.md` — new
- `docs/guides/pidgey-python/authentication.md` — new
