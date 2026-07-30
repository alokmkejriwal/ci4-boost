## Models

- Before creating a model or writing a query against one, call `model_inspector` — it lists every `App\Models\*` class with its `$table`, `$primaryKey`, `$allowedFields`, `$validationRules`, and timestamp/soft-delete settings, straight from the actual class.
- Always set `$allowedFields` explicitly and rely on it (mass-assignment protection) — never bypass it with `db_connect()->table()->insert()` unless you have a specific reason to skip Model-level protections.
- Use `$useTimestamps = true` with `$createdField` / `$updatedField` instead of managing `created_at`/`updated_at` by hand. Use `$useSoftDeletes = true` instead of hand-writing `deleted_at` filtering into every query.
- Put row-level validation in the model's `$validationRules` / `$validationMessages` (checked automatically on `insert()`/`update()`) rather than re-validating manually in the controller — reserve controller-level validation for request-shape checks the model doesn't see (e.g. confirm-password fields).
- Prefer Entities (`$returnType = App\Entities\Whatever::class`) when a row needs computed accessors/mutators or type casting, instead of doing that formatting in the controller or view.
- One model per table is the convention; for relational lookups use the model's `withDeleted()`, `like()`, `join()`-via-builder rather than N+1 loops of `find()`.
