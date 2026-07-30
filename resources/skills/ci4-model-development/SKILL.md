---
name: ci4-model-development
description: Create and modify CodeIgniter 4 Model classes correctly — table binding, allowed fields, validation, timestamps, soft deletes, and entities.
---

# CodeIgniter 4 Model Development

## When to use this skill

Use this when creating a new `App\Models\*` class, adding fields/validation to an existing one, or writing queries through a model.

## Workflow

1. Call the `model_inspector` MCP tool first to see if a model for this table already exists and what conventions the project already follows (naming, `$returnType`, whether Entities are used).
2. Call `database_schema` with `filter` set to the table name to get the real column list/types before deciding `$allowedFields`.
3. Scaffold with `php spark make:model Whatever --dbgroup default` rather than hand-writing the boilerplate.

## Conventions

```php
<?php

namespace App\Models;

use CodeIgniter\Model;

class OrderModel extends Model
{
    protected $table            = 'orders';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array'; // or an Entity class
    protected $useSoftDeletes   = true;

    protected $allowedFields = ['customer_id', 'status', 'total'];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    protected $validationRules = [
        'customer_id' => 'required|integer',
        'status'      => 'required|in_list[pending,paid,shipped,cancelled]',
        'total'       => 'required|decimal',
    ];
}
```

- Never mark a column `$allowedFields` if it should only ever be set server-side (e.g. `status` transitions driven by business logic) — mutate those with a dedicated method instead of mass assignment.
- If the table needs computed/cast attributes, add an `App\Entities\Order` extending `CodeIgniter\Entity\Entity` and point `$returnType` at it, rather than formatting in the controller.
- Relations aren't automatic like Eloquent — write explicit methods (`ordersForCustomer($id)`) using the query builder or `withDeleted()`/`join()`, and keep them on the model, not scattered across controllers.
