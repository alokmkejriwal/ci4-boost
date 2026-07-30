---
name: ci4-restful-api
description: Build JSON REST endpoints in CodeIgniter 4 using ResourceController, resource routes, and proper HTTP status codes.
---

# CodeIgniter 4 RESTful API Development

## When to use this skill

Use this when adding a JSON API endpoint or controller to a CodeIgniter 4 project.

## Workflow

1. Call `route_list` to confirm the resource path isn't already routed, and to see the naming/versioning convention already in use (e.g. `api/v1/...`).
2. Call `filter_list` to see if an `auth`/API-key filter already exists that this route should use.
3. Scaffold with `php spark make:controller Api/Orders --restful`.

## Conventions

```php
<?php

namespace App\Controllers\Api;

use App\Models\OrderModel;
use CodeIgniter\RESTful\ResourceController;

class Orders extends ResourceController
{
    protected $modelName = OrderModel::class;
    protected $format    = 'json';

    public function index()
    {
        return $this->respond($this->model->findAll());
    }

    public function show($id = null)
    {
        $order = $this->model->find($id);

        return $order
            ? $this->respond($order)
            : $this->failNotFound("Order {$id} not found.");
    }

    public function create()
    {
        $data = $this->request->getJSON(true);

        if (! $this->model->insert($data)) {
            return $this->failValidationErrors($this->model->errors());
        }

        return $this->respondCreated(['id' => $this->model->getInsertID()]);
    }
}
```

Routing:

```php
$routes->group('api/v1', ['namespace' => 'App\Controllers\Api'], static function ($routes) {
    $routes->resource('orders', ['controller' => 'Orders']);
});
```

- Use `respond()`/`respondCreated()`/`respondNoContent()`/`failNotFound()`/`failValidationErrors()`/`failUnauthorized()` — never `return json_encode(...)` with a manually set status code.
- Validate via the model's `$validationRules` (surfaced automatically through `failValidationErrors($this->model->errors())`) instead of duplicating rules in the controller.
- Version APIs with a route group prefix (`api/v1`) rather than a query parameter, so breaking changes can live alongside the old version.
