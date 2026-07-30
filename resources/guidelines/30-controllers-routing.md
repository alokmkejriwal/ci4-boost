## Controllers, Routing & Filters

- Check `route_list` before adding a route to avoid clashing with an existing one, and to see the actual pattern/verb/filters bound to a URL you're about to touch.
- For JSON APIs, extend `CodeIgniter\RESTful\ResourceController` and use `$this->respond()`/`respondCreated()`/`failNotFound()` etc. instead of hand-building response arrays and status codes.
- Cross-cutting concerns (auth checks, CORS, rate limiting, request logging) belong in a Filter (`app/Filters/`), registered in `app/Config/Filters.php` — check `filter_list` first so you extend/reuse an existing filter instead of duplicating logic in a controller's `initController()`.
- Route groups (`$routes->group('api', ['filter' => 'auth'], ...)`) are preferred over repeating a filter on every individual route.
- Use named routes (`$routes->get('users/(:num)', 'Users::show/$1', ['as' => 'user.show'])`) and build links with `route_to('user.show', $id)` rather than hardcoding URL strings, so refactors don't silently break links.
- When you need to hand the user (or a redirect) a full URL, use the `get_absolute_url` MCP tool or `base_url()`/`site_url()` — never string-concatenate a domain.
