# Verify and shorten the README

1. Check every option, default, code and message rule in the guide against the code and its tests.
2. Run the Python and Django examples in the `clients_python` compose service against a local test server (`tests/support/server.py`), never a real host. Take expected outputs from those runs.
3. Confirm that everything in the README is in the guide, then shorten the README to installation, one example and an absolute link to `https://github.com/darthjee/pidgey/blob/main/docs/guides/pidgey-python/README.md`, like `clients/nodejs/README.md`.
4. Check that every relative link and anchor resolves, then run `make clients-python-checks`.

## Files to Change
- `clients/python/README.md` — shortened to a pointer to the guide
- `docs/guides/pidgey-python/*.md` — fixes found by the checks
