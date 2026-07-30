## Authentication (CodeIgniter Shield)

Call `shield_info` first — if it reports `installed: false`, this project has no auth package installed yet and this section doesn't apply; don't assume Shield conventions on a project that rolled its own auth.

If Shield is installed:

- Don't hand-roll session/login logic — use Shield's `auth` filter on routes/groups that need protection, and its `AuthenticatorInterface` (`auth()->getAuthenticator()`) rather than reading `$_SESSION` directly.
- Use Shield's group/permission helpers (`auth()->user()->can('permission')`, `inGroup('group')`) for authorization checks instead of custom role columns.
- Password/token handling, activation, and reset flows are provided by Shield — extend its controllers/views rather than reimplementing the flow.
- Check `shield_info`'s `auth_groups` output before adding a new permission or group so you extend the existing set instead of introducing a parallel one.
