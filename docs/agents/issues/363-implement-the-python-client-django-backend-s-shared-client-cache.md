# Issue: Implement the Python client Django backend's shared client cache

## Description

Split out of #351 (row 6 of the Python client breakdown, epic #271): the Django backend's shared client cache and token hygiene.

- Owner: `python`.
- Depends on: #351. #351 resolves the options and builds its client through one helper, with no cache. This issue turns that helper into the shared cache.
- Specs: [django.md > Security and performance](docs/agents/specs/python-client/django.md#security-and-performance) (the client reuse, token digest, fork safety and debug-report points), [django.md > Testing](docs/agents/specs/python-client/django.md#testing) (the matching cases).

### Scope

- **In:** the cache, the `@sensitive_variables()` hygiene, removing the interim `finally`, the tests listed above, the as-built docs.
- **Out:** any change to `PidgeyClient` or its pool (already thread- and fork-safe, `close()` safe while in use); normalizing equivalent options in the key (see Edge cases); the first release (#355).
- **Placement:** the cache is its own private module, `pidgey_client/django/_cache.py` (a `_ClientCache` with a `_State` of lock, `OrderedDict` entries and PID, the same shape as `_pool.py`). `_settings._client_for` stays the single helper that reads `settings.PIDGEY_TOKEN`: it resolves the options, computes the key and the token digest, and asks the cache.

## Problem

Django builds a new backend per `send_mail`, and #351's backend builds its own `PidgeyClient` in each one and closes its kept connections after every `send_messages`, so every email pays a TCP + TLS handshake. The helper that reads `settings.PIDGEY_TOKEN` is not yet hidden from Django's debug reports. No release ships until this is done (#355).

## Expected Behavior

- A process-wide client cache keyed by every resolved option (base URL, `timeout`, `total_timeout`, `max_retries`, `retry_delay`, `retry_ambiguous`, `allow_insecure_http`) and `HMAC-SHA-256(salt, token)`, with the salt from `secrets.token_bytes(32)` at import.
- An LRU bounded at 8 entries: a lookup moves its entry to the most recent end, and adding a ninth evicts the least recently used entry and `close()`s its client.
- Fork safety: the state (lock, entries, PID) is one object. The PID is checked before the lock is taken, and in a new PID the state is replaced with a single assignment, dropping inherited clients without `close()`.
- `open()` returns `False` and `close()` leaves the shared client alone (already so in #351).
- Remove #351's interim `finally` in `send_messages` that closes the client's kept connections, so connections stay pooled across `send_mail` calls.
- The helper that reads `settings.PIDGEY_TOKEN` is decorated with bare `@sensitive_variables()`. The backend never stores the raw token, and `repr(backend)` shows no option values.
- Tests (inside the 100 % coverage):
  - two `send_mail` calls share one client (one TCP connection);
  - `override_settings` gives a different client, including when only `PIDGEY_ALLOW_INSECURE_HTTP` changes;
  - LRU eviction closes the evicted client, and a recently used one survives;
  - after `os.fork()` (POSIX) with the lock held by another thread, the child's `send_mail` completes;
  - `get_safe_settings()["PIDGEY_TOKEN"]` is cleansed;
  - a debug report of an `ImproperlyConfigured` raised in the helper shows no frame variable holding the token.
- As-built docs updated in the same change set.

## Solution

### Design decisions

- **The token never crosses into the cache module.** The cache API takes a key and a client, never the token or a factory that captures it: `get(key) -> PidgeyClient | None` and `add(key, client) -> PidgeyClient`. On a miss `_client_for` builds the client itself (inside its `@sensitive_variables()` frame) and calls `add`. So the token stays in the one decorated frame, and no `functools.partial` (whose `repr` shows its arguments) or closure carries it elsewhere.
- **Build outside the lock, put-if-absent inside it.** The constructor runs outside the lock. `add` keeps the entry another thread may have added for the same key in the meantime, returns that client, and closes the redundant fresh one (it has no connections yet). The lock is held only for dict operations.
- **Close outside the lock.** `add` takes the evicted (or redundant) client out under the lock and calls its `close()` after releasing the lock, as `_Pool.close()` does with idle connections, so a blocking socket close never stalls other threads.
- **Key:** a tuple of the resolved option values in `_SETTINGS` order (an absent option as a sentinel), plus the token digest. Values only reach the cache after the constructor has accepted them.

### Edge cases

- **Invalid configuration:** `_client_for` raises `ImproperlyConfigured` before `add`, so a refused configuration never creates an entry, and the next call retries the constructor and raises again.
- **Unhashable option value** (for example a list in `PIDGEY_TIMEOUT`): the `get` lookup's `TypeError` is treated as a miss. The constructor then refuses the value (every valid option is a `str`, `int`, `float` or `bool`), giving the usual `ImproperlyConfigured`.
- **Equivalent but unequal options** (`https://x` vs `https://x/`, an absent setting vs one set to its default value, `5` vs `5.0`) give separate entries. This is harmless (each client is correct for its options) and costs at most a few of the 8 slots. Not normalized.
- **Token rotation in a long-running process:** the new token gives a new key. The old client is evicted by the LRU in due course and is never served for the new token.
- **Evicting a client another thread is using:** safe; the pool closes in-use connections when they are given back and the client stays usable (library guarantee).

### Backward compatibility

- No public API change. Behaviour change: connections now outlive `send_messages` and are reused across `send_mail` calls and across backend instances with the same configuration.
- `tests/unit/django/test_backend.py::test_a_connection_is_reused_across_sends` currently asserts `server.connections == 3` with an "Until #363" comment. It becomes `== 1`.
- As-built docs to update: replace the "Client lifetime (until #363)" section of `docs/agents/clients/python.md` (and its status lines at the top), and the #363 mentions in `docs/agents/specs.md` and `docs/agents/specs/python-client.md`. Release-gate references to #363 (`packaging.md`, `deployment/operations.md`) stay as they are: they are ticked by the release (#355), not here.

### Testing strategy

- **Isolation:** an autouse fixture in `tests/unit/django/conftest.py` replaces the cache's state with a fresh one before each test and closes the clients left in it afterwards. Reaching into the private `_state` follows the precedent of `test_pool.py`.
- **One TCP connection:** asserted with the scripted server's `connections` counter (`server.connections == 1` after two `send_mail` calls), plus identity of the cached client.
- **`override_settings` gives a different client:** asserted by client identity, one case per option, including `PIDGEY_ALLOW_INSECURE_HTTP` alone.
- **LRU:** 9 distinct configurations; the least recently used client is closed (its pool's idle connections are closed), and a client looked up again just before the ninth survives.
- **Fork, in two tests:**
  - A unit test (all platforms) that simulates the fork as `test_pool.py` does: set the state's `pid` to another value and hold its lock, then check that the next lookup gets a fresh state and that the inherited clients were not closed. This covers the branch for the 100 % coverage.
  - A real `os.fork()` test (`skipif` not POSIX). A helper thread acquires the cache lock and **exits** without releasing it, so the lock is held at the fork while only one thread runs. This avoids Python 3.12+'s `DeprecationWarning` for forking with live threads. The child calls `send_mail` and leaves with `os._exit(0)` on success, `os._exit(1)` on failure. The parent `waitpid`s it, and the pytest `timeout = 10` already bounds a deadlock.
- **Debug hygiene:** `get_safe_settings()["PIDGEY_TOKEN"]` is the cleansed substitute, and a debug report (`ExceptionReporter(...).get_traceback_frame_variables`) of an `ImproperlyConfigured` raised in `_client_for` shows no frame variable holding the token. `repr(backend)` contains no option value.
- Integration tests are unchanged (one configuration; the shared client is exercised implicitly).

### Performance and security

Covered by the spec and re-checked against the code: the keyed digest keeps the raw token out of the cache's keys; the backend keeps a reference to the shared client only (whose token is the library's `_Secret`), never the raw token; idle connections per client are capped at 10 by the pool, so at most 8 × 10 idle sockets per process.
