## Database (MariaDB)

- Check real schema before writing queries: call `database_schema` (with `summary: true` first, then request details for the specific tables you need with `filter`) rather than assuming column names or types.
- Prefer the Query Builder (`$this->db->table('x')` / `$model->builder()`) or a Model over raw SQL. Reach for raw SQL only for things the builder genuinely can't express (window functions, complex CTEs, vendor-specific syntax).
- If you do need to inspect data ad hoc, use the `database_query` MCP tool (read-only: SELECT/SHOW/EXPLAIN/DESCRIBE only) rather than asking the user to run a query for you.
- MariaDB specifics to keep in mind: `ENGINE=InnoDB` for anything needing foreign keys or transactions; prefer `utf8mb4` / `utf8mb4_unicode_ci` for new tables; MariaDB's `JSON` type is an alias for `LONGTEXT` with a `CHECK` constraint, not a native binary JSON type — don't assume Postgres/MySQL-8 JSON functions all behave identically.
- Table prefixes: if `app/Config/Database.php` sets a `DBPrefix`, never hardcode the prefix in queries — the Query Builder and Model apply it automatically, and the `database_query` tool applies it to raw SQL for you too.
- Use transactions (`$db->transStart()` / `transComplete()`, or `$db->transException(true)` with try/catch) for any multi-statement write that must be atomic.
- Foreign keys and indexes belong in migrations, not created ad hoc — check `migration_status` before assuming a column/constraint already exists in the target environment.
