# Laravel multi-module development

Use the source project's module organization as a portable pattern, not as a package or a claim that Laravel automatically discovers modules. Inspect the target first and reuse its existing module architecture if present.

## Source pattern

- Modules live under `app/Modules/{Module}` with the matching `App\Modules\{Module}` namespace. Controllers and request classes are organized under `Http/Controllers` and `Http/Requests`; module service providers live under `Providers`.
- The source project registers its three module providers explicitly in `bootstrap/providers.php`. Their current `boot()` methods are empty: they do not discover modules or register routes. Create a provider only if it is needed or the target's convention requires one.
- Models and shared support code can remain outside the module directories. A module directory or route prefix alone does not provide authorization, tenant isolation, separate databases, or separate deployment.
- The source project's attribute route scanner scans `app/Modules`; group metadata supplies each URL prefix and group middleware. Controllers declare their own route group, prefix, HTTP method and any additional middleware. This routing implementation is separate from the module providers.

## Before integration

1. Inspect the target's PHP and Laravel versions, Composer PSR-4 mapping, existing providers and bootstrap, module directories, route registration, middleware, authentication and tests. Verify version-specific APIs in the installed framework's documentation. Preserve existing behavior and use the target's conventions when they differ.
2. Decide the module name, namespace, responsibilities, dependencies, URL prefix and authorization boundary with the user when these are not clear. Do not copy the source project's names, URL prefixes, authentication abilities, API response shape or business logic as defaults.
3. Check whether the target already has module discovery or an attribute router. Do not add a competing implementation or dependency without approval.

## Create or integrate a module

1. Create only the directories and classes the module needs. With the standard `App\\` to `app/` PSR-4 mapping, a controller in `app/Modules/Example/Http/Controllers` uses `App\Modules\Example\Http\Controllers`. Respect the target's actual autoload mapping and case.
2. If a module provider is needed, extend Laravel's `ServiceProvider` and register its class using the target Laravel version's provider mechanism. For the source project's Laravel version, append it to the existing `bootstrap/providers.php` array; preserve the other providers. Put container bindings in `register()` and boot-time setup in `boot()` when needed. Do not add an empty provider merely to make routes discoverable.
3. If controller-declared routes are requested, read `attribute-routing.md`. Inspect the bundled implementation and the target bootstrap, then configure the scanner path and a uniquely named route group. Add a controller with the corresponding group, prefix, route name and middleware. Register the attribute registrar only once and do not duplicate API prefixes or middleware.
4. Preserve explicit authentication, authorization and data-scoping rules at the actual request and query boundaries. A module prefix or separate controller is not a security boundary. Reuse shared models and services when appropriate, and avoid copying business controllers from the source project.
5. When migrating existing routes, compare HTTP methods, URLs, names and middleware before removing old definitions. Check for collisions with native routes and between registration calls; the bundled attribute registrar only detects duplicates within one call.

## Example

With the source project's attribute router installed and a configured `example` group:

```php
namespace App\Modules\Example\Http\Controllers;

use App\Routing\Attributes\Get;
use App\Routing\Attributes\Prefix;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('example')]
#[Prefix('health')]
class HealthController
{
    #[Get('/index', name: 'example.health')]
    public function index(): array
    {
        return ['status' => 'ok'];
    }
}
```

Set the group's prefix and middleware for the target rather than copying the source configuration. The returned array is illustrative; follow the target's response conventions. This example does not require a module service provider.

## Verify and troubleshoot

- Check Composer can autoload the module's actual class and any registered provider. Confirm the application boots with its existing providers intact.
- Inspect the real route table and test the module's endpoint, route name, effective prefix and middleware. Test unauthorized access and tenant/data isolation when applicable, as well as a route or provider conflict when the change could introduce one.
- In an isolated environment, verify route caching and cached requests when using attribute routing. Do not clear or replace a shared environment's existing route cache without permission.
- If an endpoint is missing, check the module path and namespace, scanner enabled setting, `RouteGroup`, configured group, registrar invocation and existing route cache. A module provider being registered does not imply its controllers were scanned. If a provider fails to load, check its class name, autoload mapping and provider registration separately.
- Run the narrowest relevant tests and target-required formatting checks; report any unresolved compatibility or collision issue.
