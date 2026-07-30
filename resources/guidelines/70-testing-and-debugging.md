## Testing & Debugging

- CodeIgniter 4's test suite is PHPUnit-based via `CIUnit` base classes (`CodeIgniter\Test\CIUnitTestCase`, `CodeIgniter\Test\FeatureTestCase`, `CodeIgniter\Test\DatabaseTestTrait`). Use `$this->withRoutes()->call('GET', '/path')`-style feature tests for HTTP behavior instead of only unit-testing a model in isolation.
- Use `DatabaseTestTrait` (`$refresh = true`, `$seed = ...`) so DB tests run against a clean, migrated schema instead of relying on whatever happens to be in a shared dev database.
- Don't guess why something failed — call `last_error` to read the most recent ERROR/CRITICAL log entry with its stack trace, and `read_log_entries` for broader recent context, before asking the user to paste logs.
- `evaluate_code` (if enabled in `app/Config/Boost.php`) can run one-off PHP in the booted app context to check an assumption (e.g. what a model method actually returns) — it is disabled by default because it's equivalent to shell access; never suggest enabling it outside local development.
