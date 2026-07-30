---
name: ci4-migration-authoring
description: Write CodeIgniter 4 database migrations with the Forge class — tables, columns, indexes, foreign keys, and safe up()/down() pairs — for MariaDB.
---

# CodeIgniter 4 Migration Authoring

## When to use this skill

Use this when a schema change is needed: new table, new column, new index/foreign key, or a data-shape change.

## Workflow

1. Call `migration_status` to see what's already applied so you don't duplicate a change.
2. Call `database_schema` (filtered to the affected table) to see the exact current column set before altering it.
3. Scaffold with `php spark make:migration AddStatusToOrders`.

## Conventions

```php
<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddStatusToOrders extends Migration
{
    public function up()
    {
        $this->forge->addColumn('orders', [
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['pending', 'paid', 'shipped', 'cancelled'],
                'default'    => 'pending',
                'after'      => 'total',
            ],
        ]);

        $this->forge->addKey('status'); // non-unique index, applied via processIndexes on next addTable-style call if creating fresh
    }

    public function down()
    {
        $this->forge->dropColumn('orders', 'status');
    }
}
```

New table with a foreign key:

```php
public function up()
{
    $this->forge->addField([
        'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
        'customer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
        'total'       => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0],
        'created_at'  => ['type' => 'DATETIME', 'null' => true],
        'updated_at'  => ['type' => 'DATETIME', 'null' => true],
    ]);
    $this->forge->addPrimaryKey('id');
    $this->forge->addForeignKey('customer_id', 'customers', 'id', 'CASCADE', 'CASCADE');
    $this->forge->createTable('orders');
}

public function down()
{
    $this->forge->dropTable('orders');
}
```

- Always write a working `down()` — a migration nobody can revert is a liability, especially before it's deployed.
- Use `ENGINE=InnoDB` (CodeIgniter's default Forge behavior for MariaDB/MySQL) whenever the table needs foreign keys or transactions.
- Prefer `ENUM`/`in_list` validation over a separate lookup table only for genuinely fixed, rarely-changing value sets; use a real table + foreign key for anything that grows (statuses users can configure, categories, etc.).
- Run `php spark migrate:status` (or the `migration_status` MCP tool) again after writing the migration to confirm it's picked up before telling the user it's ready.
