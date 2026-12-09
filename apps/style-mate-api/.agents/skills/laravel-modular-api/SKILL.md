---
name: laravel-modular-api
description: "Use for Laravel module architecture, controller attribute routing, or API request/response integration. Build, port, extend, or troubleshoot modules and providers; install or diagnose controller-declared routes, native route registration and route caching; or integrate response middleware, form requests, authorization and exception handling. Use this skill for a single area or when combining them into a modular API."
---

# Laravel modular API

This skill covers three related areas: module organization, controller attribute routing, and API request/response integration. Use only the relevant reference for a focused task; read all three when assembling the complete pattern. The bundled examples are portable starting points, not a package or a reason to overwrite target files. The router requires PHP 8.1 or later and the bootstrap example comes from Laravel 13, so check the target's actual PHP and Laravel versions and version-specific APIs first.

## Resources

- `references/multi-module.md`: module organization, providers, integration and checks. Read for module structure or provider work.
- `references/attribute-routing.md`: attribute router installation, registration, constraints and troubleshooting. Read for controller-declared routes or route-cache issues.
- `references/api-contract.md`: exact response behavior, bootstrap integration, authorization and optional mobile validation. Read for API response, request or exception behavior.
- `assets/Routing/` and `assets/attribute-route.php`: portable routing implementation and source-project configuration to adapt.
- `assets/ApiResponseMiddleware.php`, `assets/BasicRequest.php`, `assets/helper.php`: source-derived response, request and helper examples.
- `assets/bootstrap-app.php`: source-derived Laravel 13 bootstrap example. Unlike the source, it exposes exception details only when `config('app.debug')` is true and hides unexpected and HTTP 5xx exception messages when debug is false.

## Workflow

1. Inspect the target's existing module layout, Composer autoloading, bootstrap, routes, middleware, authentication, validation, exception handling and tests as relevant to the request. Reuse its existing architecture and APIs; do not introduce a competing router or change dependencies without approval.
2. Select the applicable reference: module structure/provider work (`multi-module.md`), controller attributes and route registration (`attribute-routing.md`), or API response/request/exception behavior (`api-contract.md`). For an end-to-end modular API integration, follow all three.
3. Decide target-specific module names, paths, groups, prefixes, middleware, response compatibility and access boundaries. Adapt assets selectively; do not overwrite existing classes, routes, bootstrap configuration or helper functions. Avoid duplicate API prefixes and middleware, and preserve Laravel's native route dispatch, model binding and dependency injection.
4. Register only what the target needs. A module provider is not required merely for route discovery. Ensure the `ajax` helper is autoloaded before its middleware runs; an example file is not automatically loaded by Composer. The optional `mobile` rule is independent of route discovery.
5. Match authentication and authorization to the target. `BasicRequest::authorize()` returning true does not grant authorization; protect actions using policies, gates or middleware. Set `APP_DEBUG=false` in production and protect debug-enabled environments from untrusted users.
6. Verify the affected behavior: module/provider loading, effective route methods/URLs/names/middleware, API response and HTTP status contract, validation and authentication failures, authorization boundaries, exception behavior with debug on/off, and route caching as applicable. Check collisions with native routes. Use an isolated environment for cache checks; do not overwrite a shared route cache.

Do not silently migrate the source's business-code-in-HTTP-200 contract to HTTP status codes or vice versa. Confirm intended compatibility before changing an existing API. Report which source behaviors were retained or deliberately changed.
