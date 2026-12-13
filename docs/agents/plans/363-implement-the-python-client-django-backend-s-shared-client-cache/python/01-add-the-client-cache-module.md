# Add the client cache module

Create `pidgey_client/django/_cache.py`, modelled on `pidgey_client/_pool.py` (its `_State` and `_current()` PID check).

- `_State`: `lock = threading.Lock()`, `entries: OrderedDict[tuple[object, ...], PidgeyClient]`, `pid = os.getpid()`.
- `_ClientCache` with `capacity = 8` and a `_state` attribute:
  - `_current()`: reads `self._state`; if `state.pid != os.getpid()`, assigns a fresh `_State()` in **one** assignment and returns it, **before** taking any lock. The inherited clients are dropped without `close()`.
  - `get(key)`: under the lock, looks the key up and `move_to_end`s a hit. An unhashable key (`TypeError`) is a miss, returning `None`, so the caller's constructor gives the usual refusal.
  - `add(key, client)`: under the lock, if the key is already present (another thread won), keeps and returns that client and marks the given one for closing; otherwise stores it at the most recent end and, past `capacity`, pops the least recently used entry for closing. After releasing the lock, `close()`s whatever was marked. Returns the client kept.
- A module-level instance (for example `_CACHE = _ClientCache()`) and a module-level `_SALT = secrets.token_bytes(32)` plus a `token_digest(token: str) -> bytes` helper (`hmac.new(_SALT, token.encode(), hashlib.sha256).digest()`); the digest helper takes the token as an argument and keeps no reference to it.
- No `__repr__` that shows the keys is needed: they hold no raw token.

## Files to Change

- `clients/python/src/pidgey_client/django/_cache.py` — new: `_State`, `_ClientCache`, `_CACHE`, `_SALT`, `token_digest`.
