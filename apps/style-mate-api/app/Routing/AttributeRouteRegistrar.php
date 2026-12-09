<?php

declare(strict_types=1);

namespace App\Routing;

use App\Routing\Attributes\RouteGroup;
use Illuminate\Support\Facades\Route;
use RuntimeException;

class AttributeRouteRegistrar
{
    public function __construct(private readonly AttributeRouteScanner $scanner) {}

    public static function register(?string $module = null): void
    {
        app(self::class)->registerRoutes($module);
    }

    public function registerRoutes(?string $module = null): void
    {
        $routes = $this->scanner->scan($module);
        $registeredUris = [];
        $registeredNames = [];

        foreach (Route::getRoutes()->getRoutes() as $existingRoute) {
            foreach ($existingRoute->methods() as $method) {
                $registeredUris[$method.' '.$existingRoute->uri()] = $existingRoute->getActionName();
            }

            if ($existingRoute->getName() !== null) {
                $registeredNames[$existingRoute->getName()] = $existingRoute->getActionName();
            }
        }

        foreach ($routes as $route) {
            $group = config('attribute-route.groups.'.$this->routeGroup($route['controller']), []);
            $groupPrefix = $group['prefix'] ?? null;

            if (! is_string($groupPrefix) || $groupPrefix === '') {
                throw new RuntimeException("Route group is not configured for {$route['controller']}.");
            }

            $uri = $this->joinUri($groupPrefix, $route['uri']);

            $methods = $route['http_method'] === 'GET' ? ['GET', 'HEAD'] : [$route['http_method']];
            foreach ($methods as $method) {
                $methodUriKey = $method.' '.$uri;
                if (isset($registeredUris[$methodUriKey])) {
                    throw new RuntimeException("Duplicate route detected: {$methodUriKey} ({$registeredUris[$methodUriKey]} and {$route['controller']}@{$route['method']}).");
                }
            }

            if ($route['name'] !== null && isset($registeredNames[$route['name']])) {
                throw new RuntimeException("Duplicate route name detected: {$route['name']} ({$registeredNames[$route['name']]} and {$route['controller']}@{$route['method']}).");
            }

            foreach ($methods as $method) {
                $registeredUris[$method.' '.$uri] = $route['controller'].'@'.$route['method'];
            }
            if ($route['name'] !== null) {
                $registeredNames[$route['name']] = $route['controller'].'@'.$route['method'];
            }

            $routeRegistrar = Route::middleware([...($group['middleware'] ?? []), ...$route['middleware']]);
            $registeredRoute = $routeRegistrar->{strtolower($route['http_method'])}($uri, [$route['controller'], $route['method']]);

            foreach ($route['where'] ?? [] as $parameter => $pattern) {
                $registeredRoute->where($parameter, $pattern);
            }

            if ($route['name'] !== null) {
                $registeredRoute->name($route['name']);
            }
        }
    }

    /** @param class-string $controller */
    private function routeGroup(string $controller): string
    {
        $attributes = (new \ReflectionClass($controller))->getAttributes(RouteGroup::class);

        $attribute = $attributes[0] ?? null;

        return $attribute?->newInstance()->group ?? '';
    }

    private function joinUri(string $prefix, string $uri): string
    {
        return trim(trim($prefix, '/').'/'.trim($uri, '/'), '/');
    }
}
