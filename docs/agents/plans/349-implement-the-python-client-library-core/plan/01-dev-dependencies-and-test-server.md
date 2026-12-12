# Development dependencies and the local test server

Add the development tools this issue needs, and build the scripted local HTTP/TLS server every later step tests against (testing.md > Local test server).

- Add `datamodel-code-generator`, `jsonschema` and `trustme` to `[tool.poetry.group.dev.dependencies]`, each pinned exactly (`==`). Use the current releases that support Python 3.11–3.15. Regenerate `poetry.lock` in the `clients_python` service (`poetry lock`). The runtime `dependencies = []` stays empty.
- `tests/support/__init__.py` and `tests/support/server.py`: a `ThreadingHTTPServer` subclass with `protocol_version = "HTTP/1.1"` in a daemon thread, bound to `("127.0.0.1", 0)`.
  - **Scripted behaviours**, queued one per expected request: respond (status, headers, body), delay before answering, drip the body one byte at a time with a pause, drop the connection after reading the request, stall past the deadline, close an idle keep-alive connection, oversized body (chunked and with `Content-Length`), and an echo of the request's token. A request beyond the script answers `500` and is reported as a failure at teardown.
  - **Records** every request (method, path, headers, raw body bytes) and **counts accepted TCP connections**.
  - **Teardown** closes every tracked socket, then `shutdown()` and `server_close()`.
- `tests/conftest.py` (or `tests/unit/conftest.py`) fixtures:
  - `server`: plain HTTP; `base_url` is `http://127.0.0.1:<port>`, never `localhost`.
  - `tls_server`: the same server wrapped with a `trustme` CA and a certificate for `127.0.0.1`, exposing the CA PEM path for `monkeypatch.setenv("SSL_CERT_FILE", ...)`.
  - `refused_port`: bind port 0, read the port, close the socket.
  - A placeholder token constant (`pdg_example…`, at least 16 visible ASCII characters).
- Make sure mypy strict and ruff pass on `tests/support/` (it is typed test code).

## Files to Change
- `clients/python/pyproject.toml` — three pinned dev dependencies.
- `clients/python/poetry.lock` — regenerated.
- `clients/python/tests/support/__init__.py` — new.
- `clients/python/tests/support/server.py` — new: the scripted server.
- `clients/python/tests/unit/conftest.py` — new: `server`, `tls_server` and `refused_port` fixtures, placeholder token.
