# Connection pool

Implement the lock-protected, fork-safe pool of idle connections (library.md > Connection reuse and thread-safety, stale keep-alive connection).

- `_PoolState`: a `threading.Lock`, a LIFO idle list and the PID it was built in. `_Pool` holds one state.
- **Take:**
  - Check `os.getpid()` against the state's PID **before** taking the lock. On a mismatch, replace the whole state with a fresh one (new lock, empty list, current PID) by a single attribute assignment, dropping the inherited connections without closing them.
  - Under the lock, pop an idle connection. Outside the lock, run the stale probe: `select.select([sock], [], [], 0)`, where readable means stale, so discard it and try the next one. When none is usable, return `None` so the transport opens a fresh connection.
  - The lock is never held across I/O.
- **Return:**
  - keep the connection only after a fully read response without `Connection: close`, at most 10 idle connections (extras are closed);
  - after `close()` was called, close it on return instead.
- **`close()`:** close every idle connection and mark in-use ones (a generation counter) to be closed on return. The pool stays usable afterwards.
- Connections are `http.client.HTTPConnection` / `HTTPSConnection` built with `ssl.create_default_context()`. TLS verification is always on, and there is no proxy support (`http.client` ignores `HTTP(S)_PROXY`).
- Unit tests for the pool live with the transport and client tests (steps 06–08), since they need real sockets. Here, add only the pure state tests: PID mismatch rebuilds the state without touching the old lock (simulate by setting the stored PID).

## Files to Change
- `clients/python/src/pidgey_client/_pool.py` — new.
- `clients/python/tests/unit/test_pool.py` — new: state replacement, LIFO order, idle cap, close semantics.
