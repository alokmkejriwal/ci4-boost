## Migrations & Seeders

- Check `migration_status` before writing a new migration so you know what's already been applied in this environment, and don't assume the dev DB matches migration files on disk.
- One migration per logical schema change; name it descriptively (`spark make:migration AddStatusToOrders`) rather than accumulating unrelated changes in one file.
- Always implement both `up()` and `down()` — a migration that can't be rolled back is a liability.
- Use `$this->forge->addForeignKey()` / the `Forge` class for constraints rather than raw `ALTER TABLE` strings, so the migration stays portable across the DB drivers the Forge supports.
- Seeders (`app/Database/Seeds/`) are for reference/demo data, not for schema changes — schema changes always go in a migration.
