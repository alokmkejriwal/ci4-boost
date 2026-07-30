## Validation

- Call `validation_rule_list` before adding a new rule group — reuse an existing named group (e.g. `login`, `signup`) instead of redefining the same rules inline in a controller.
- Prefer named rule groups declared in `app/Config/Validation.php` over inline rule arrays scattered across controllers, so the same rule set can't drift between two endpoints that should agree.
- For reusable custom rules, add a method to a class listed in `app/Config/Validation.php`'s `$ruleSets` rather than a one-off closure.
- Use `setRules()`/`run()` with the `errors` array for API responses (`failValidationErrors()` on a `ResourceController`) instead of hand-formatting validation error JSON.
