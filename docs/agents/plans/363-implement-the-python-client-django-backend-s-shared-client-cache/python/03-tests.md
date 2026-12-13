# Tests

Keep the 100 % coverage. Cases, mostly in `tests/unit/django/` (a new `test_cache.py` for the cache itself, the Django-level cases next to the existing ones):

- **Isolation:** an autouse fixture in `tests/unit/django/conftest.py` sets `_CACHE._state = _State()` before each test and `close()`s the clients left in it afterwards.
- **Shared client:** two `send_mail` calls with the same settings → `server.connections == 1` and the same client object on both backends.
- **Different client:** `override_settings` changing each option gives a different client, including a case where only `PIDGEY_ALLOW_INSECURE_HTTP` changes; a token change gives a different client.
- **Existing test:** in `test_backend.py::test_a_connection_is_reused_across_sends`, the expectation becomes `server.connections == 1`; drop the "Until #363" comment.
- **LRU:** 9 distinct configurations; the least recently used client is closed (its pool's idle connection is closed, or a spy on `close`), and one looked up again just before the ninth survives.
- **Race:** `add` for a key already present returns the existing client and closes the given one.
- **Refused configuration:** an invalid setting raises `ImproperlyConfigured` and leaves the cache empty; an unhashable option value (for example a list in `PIDGEY_TIMEOUT`) raises `ImproperlyConfigured` too.
- **Simulated fork (every platform):** as `tests/unit/test_pool.py::test_another_process_gets_a_new_state_without_touching_the_old_one` does: set `state.pid = os.getpid() + 1`, acquire its lock, then look up: a fresh state, and the inherited clients were not closed.
- **Real fork (`skipif` not POSIX):** a helper thread acquires the cache lock and exits without releasing it (so only one thread runs at the fork, avoiding Python 3.12+'s `DeprecationWarning`); `os.fork()`; the child runs `send_mail` against the scripted server and `os._exit(0)` on success, `os._exit(1)` otherwise; the parent `waitpid`s and asserts exit status 0. The pytest `timeout = 10` bounds a deadlock.
- **Debug hygiene:** `SafeExceptionReporterFilter().get_safe_settings()["PIDGEY_TOKEN"]` is the cleansed substitute; a debug report (`ExceptionReporter(None, type, value, tb).get_traceback_frames()` / `get_traceback_frame_variables`) of an `ImproperlyConfigured` raised in `_client_for` (for example an invalid `PIDGEY_TIMEOUT` with a valid token) contains no frame variable whose value holds the token; `repr(backend)` contains no option value.

## Files to Change

- `clients/python/tests/unit/django/conftest.py` — autouse reset fixture.
- `clients/python/tests/unit/django/test_cache.py` — new: LRU, race, unhashable key, simulated and real fork.
- `clients/python/tests/unit/django/test_backend.py` — shared client, connection counts, `repr`.
- `clients/python/tests/unit/django/test_settings.py` — different client per option, refused configuration leaves no entry, debug hygiene.
