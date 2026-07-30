---
name: shield-auth-setup
description: Work with CodeIgniter Shield authentication — filters, authenticators, groups/permissions, and views — without duplicating what Shield already provides.
---

# CodeIgniter Shield Auth

## When to use this skill

Use this when adding login/registration/authorization behavior to a project. First call the `shield_info` MCP tool — if `installed: false`, Shield isn't in this project and this skill doesn't apply (don't scaffold Shield-specific code onto a project that hasn't installed `codeigniter4/shield`).

## Protecting routes

```php
// app/Config/Filters.php already registers Shield's "session" or "tokens" filter alias.
$routes->group('admin', ['filter' => 'session'], static function ($routes) {
    $routes->get('dashboard', 'Admin\Dashboard::index');
});
```

Check `filter_list` to see which Shield filter alias (`session`, `tokens`, `chain`, etc.) this project actually registered before assuming the name.

## Checking the current user

```php
if (! auth()->loggedIn()) {
    return redirect()->to('/login');
}

$user = auth()->user();

if (! $user->can('orders.approve')) {
    return redirect()->back()->with('error', 'Not authorized.');
}
```

## Groups & permissions

- Groups/permissions are configured in `app/Config/AuthGroups.php`. Call `shield_info` to see the current `auth_groups` config before adding a new group or permission — extend the existing matrix rather than introducing a parallel role system.
- Use `$user->addGroup('editor')` / `inGroup('editor')` rather than a custom `role` column on the users table.

## What not to do

- Don't write your own password hashing, session cookie handling, or "remember me" logic — Shield's authenticators already do this.
- Don't query Shield's internal tables (`auth_identities`, `auth_groups_users`, ...) directly with raw SQL for anything Shield already exposes a method for (`auth()->user()`, `$user->getGroups()`, etc.).
