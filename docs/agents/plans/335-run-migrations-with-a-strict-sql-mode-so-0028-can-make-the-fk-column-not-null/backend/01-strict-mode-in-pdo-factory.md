# Opt-in strict SQL mode in PdoFactory

Add a constructor flag to `PdoFactory`, e.g. `public function __construct(private readonly bool $strictSqlMode = false)`.
The default stays `false`, so `Container` and the existing `new PdoFactory()` call sites keep
today's behaviour.

In `options()`, build the init command from the flag:

- `false`: `SET time_zone = '+00:00'` (unchanged);
- `true`: `SET time_zone = '+00:00', sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), 'STRICT_TRANS_TABLES')`.

Keep it a single `SET` statement: `ATTR_MULTI_STATEMENTS` is `false`. Update the class
docblock to mention the opt-in strict mode and why it exists (FK column changes in migrations
need in-place ALTERs).

Unit tests in `PdoFactoryTest`:
- the default factory's init command is still exactly `SET time_zone = '+00:00'`;
- the strict factory's init command sets both `time_zone` and the strict `sql_mode`, and the
  other hardening options are identical in both.

## Files to Change
- `source/lib/Infra/PdoFactory.php` — constructor flag, init command built from it, docblock.
- `source/tests/unit/Infra/PdoFactoryTest.php` — default vs strict options.
