---
name: mariadb-query-tuning
description: Diagnose and fix slow or incorrect queries against MariaDB from a CodeIgniter 4 app using EXPLAIN, indexes, and the query builder.
---

# MariaDB Query Tuning

## When to use this skill

Use this when a query is slow, returns unexpected rows, or you need to decide whether an index is missing.

## Workflow

1. Get the real shape of the data first: `database_schema` (filtered to the relevant tables, `include_column_details: true`) so you know actual types, nullability, and existing indexes/foreign keys instead of guessing.
2. Reproduce the query with `database_query` (read-only) to see actual results/row counts.
3. Prefix the same query with `EXPLAIN` via `database_query` to see MariaDB's execution plan: watch for `type: ALL` (full table scan) on a large table, or `Using filesort`/`Using temporary` in `Extra`.
4. If an index is missing, write a migration adding it (see the `ci4-migration-authoring` skill) rather than telling the user to add it manually.

## Common fixes

- A `WHERE` clause on an unindexed column that filters a large table → add a single-column or composite index via a migration (`$this->forge->addKey(['col_a', 'col_b'])` before `createTable`, or `ALTER TABLE ... ADD INDEX` for an existing table through a migration's `up()`).
- `ORDER BY` triggering `Using filesort` on a large result set → add an index covering both the `WHERE` and `ORDER BY` columns, in that order.
- N+1 queries from looping `find()` calls → use `whereIn()` / a single join through the query builder instead.
- `LIKE '%term%'` on a large text column being slow → this can't use a normal B-tree index; consider `FULLTEXT` (MariaDB supports it on InnoDB) if this is a real search feature, not a one-off admin filter.

## Guardrails

- The `database_query` tool only ever allows read-only statements (SELECT/SHOW/EXPLAIN/DESCRIBE) — it will refuse anything else. That's intentional: schema changes always go through a migration, never an ad hoc `ALTER`/`CREATE INDEX` run through this tool.
