## CodeIgniter 4 + MariaDB — Core Conventions

This project uses CodeIgniter 4 with a MariaDB (MySQLi driver) database. An MCP server ("CodeIgniter Boost") is available with tools like `application_info`, `database_schema`, `database_query`, `model_inspector`, `route_list`, `migration_status`, `filter_list`, `event_list`, `shield_info`, and more — **use them instead of guessing**. Call `application_info` at the start of a session to confirm the PHP/CodeIgniter version and installed packages before writing version-specific code.

- Namespace root is `App\` mapped to `app/` (`App\Controllers`, `App\Models`, `App\Libraries`, `App\Filters`, `App\Entities`). Don't invent a different root namespace unless the project's `app/Config/Autoload.php` says otherwise — check it if unsure.
- Prefer the framework's own building blocks over hand-rolled ones: `CodeIgniter\Model` for data access, `Validation` service for input rules, `Filters` for cross-cutting request logic (CodeIgniter's equivalent of middleware), `Events` for decoupled hooks, and the `service()` helper / `Config\Services` for anything else the framework already provides — check `service_list` before writing a new helper class.
- Controllers extend `CodeIgniter\Controller` (or `CodeIgniter\RESTful\ResourceController` for JSON APIs). Keep business logic in Models/Services/Entities, not in controllers.
- Use `spark make:*` generators (`make:controller`, `make:model`, `make:migration`, `make:filter`, `make:seeder`, `make:entity`) to scaffold new files so they land in the right namespace with the right boilerplate.
- Never hand-write a DB connection or credentials in a controller/model — always go through `app/Config/Database.php` groups and `db_connect()` / the model's `$DBGroup`.
