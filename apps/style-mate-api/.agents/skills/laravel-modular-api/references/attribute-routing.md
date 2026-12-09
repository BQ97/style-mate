# Laravel attribute routing

This reference describes the controller-attribute router bundled under this skill's root `assets/` directory. It is a declaration and registration layer, not a request-time router. The bundled implementation is a starting point, not a Laravel package or a substitute for inspecting the target application.

## Before changing a project

1. Inspect its PHP and Laravel versions, Composer autoloading, bootstrap route registration, existing route files, middleware, controller layout, route cache and tests. Verify version-specific APIs against the installed framework's documentation. The bundled implementation requires PHP 8.1 or later; verify the target's actual PHP and Laravel compatibility.
2. Check for an existing attribute router or route package. Reuse it rather than introducing a competing system. Preserve existing URLs, names, HTTP methods, authentication, middleware ordering and model binding; do not overwrite existing files.
3. Determine the desired controller directories, group prefixes and middleware from the target project. The bundled configuration and module names are examples from the source project, not target defaults. For module structure and service providers, read `multi-module.md`; providers do not automatically register this router.

## Bundled implementation

- `assets/Routing/Attributes/`: repeatable HTTP method attributes (`Get`, `Post`, `Put`, `Patch`, `Delete`), repeatable `Middleware`, and class-level `Prefix` and `RouteGroup`.
- `assets/Routing/AttributeRouteScanner.php`: scans configured directories under the app directory, reflects concrete classes and their own public methods, and collects route metadata.
- `assets/Routing/AttributeRouteRegistrar.php`: validates duplicate method/URI and names in a registration call, then registers controller actions through Laravel's native router.
- `assets/attribute-route.php`: source-project example configuration. Adapt it; do not copy source-specific middleware or prefixes without checking the target.

These are source files to adapt into the target application, not executable scripts. Their namespace is `App\Routing`; adjust namespace and Composer autoload assumptions if the target differs. Scanned paths must be inside `app_path()` and match its PSR-4 namespace. The source project's `Get` supports `where`; the bundled scanner includes a correction that actually passes it to the registrar. Other method attributes do not support `where` unless extended and tested.

The scanner skips missing scan directories, classes that cannot be autoloaded, abstract classes and classes without `RouteGroup`; it ignores inherited public methods. It scans only when enabled. Module filtering is case-insensitive, but the selected group must still match a configured key when the registrar reads it. Review these limits when an expected route is absent.

## Integration workflow

1. If no equivalent implementation exists, integrate the bundled routing classes and adapted configuration into the target, preserving any pre-existing files. Check each group has a nonempty prefix and that its middleware aliases exist. Set the scan paths to the actual controller locations.
2. Register the registrar **once** during ordinary route registration. For example, add the following to an already-loaded API route file, preserving its other routes:

   ```php
   use App\Routing\AttributeRouteRegistrar;

   AttributeRouteRegistrar::register();
   ```

   Inspect the target bootstrap first: Laravel may already add an `api` prefix or `api` middleware when loading that file. Compose prefixes and middleware exactly once, and do not replace or discard existing routes.
3. Declare controllers using the attributes below. Class middleware precedes method middleware; configured group middleware precedes both. Route names belong on the HTTP method attribute, not a separate name attribute. Use controller class/method actions, letting Laravel handle dispatch, dependency injection, middleware and model binding.
4. Migrate routes incrementally only after comparing the old and new route tables and checking conflicts. The bundled duplicate checks cover only routes returned in **one** registrar call; they do not detect collisions with pre-existing native routes or across separate registrar calls. Check those explicitly and extend detection only when required. Never claim that these checks cover the entire Laravel route table.
5. Register at bootstrap and use Laravel's route cache in production; do not scan on each request. When routes are cached, Laravel loads the cache rather than running route registration. Rebuild the cache as part of deployment.

## Controller example

```php
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Prefix;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('example')]
#[Prefix('items')]
#[Middleware('auth')]
class ItemController
{
    #[Get('/{id}', name: 'items.show', where: ['id' => '[0-9]+'])]
    public function show(int $id): array
    {
        return ['id' => $id];
    }
}
```

Configure `example` in `attribute-route.groups`; the effective URI is its prefix plus `items/{id}`. Use the target application's real auth and controller conventions.

For example, adapt the bundled config so its scan path points to the actual modules and its group supplies a target-specific prefix:

```php
'paths' => [app_path('Modules')],
'groups' => [
    'example' => [
        'prefix' => 'api/example',
        'middleware' => ['api'],
    ],
],
```

This snippet assumes the enclosing route registration does not already apply that prefix or middleware. It is not a complete config file.

## Troubleshooting

- A route missing from `route:list`: inspect the route cache, enabled flag, configured path and autoloading, exact group key, class attribute and public declaring method. Verify the registrar is actually loaded by the target bootstrap.
- A wrong URL or repeated middleware: check both the enclosing Laravel route group and the configured group, followed by class and method attributes.
- An unexpected parameter match or route shadowing: check the effective constraints and ordering in the actual route table, including existing native routes. The scanner sorts its routes by HTTP method, URI, controller and action rather than declaration order.
- A duplicate exception only establishes a conflict among routes in that registration call. Inspect the full route table for other conflicts.

## Verify

- Add focused tests for the target's real route contracts, including paths, methods, names, group/class/method middleware order, repeatable attributes, duplicate method/URI and name errors, and missing group configuration. Include collisions with native routes and separate registration calls if those are supported.
- Test `where` through the registered route and an invalid request, plus real controller dispatch and model binding where used. The registrar applies constraints to Laravel's route; it does not perform matching itself.
- Compare `php artisan route:list --except-vendor` before and after migration. Check `route:cache` and `route:clear` using the target's supported Artisan options, then exercise the cached route. These commands modify route-cache files: use an isolated test environment or get permission before changing a shared cache, and preserve its previous state.
- Run the narrowest relevant tests and formatter required by the target. Report any unsupported registration patterns or remaining route collisions rather than silently accepting them.
