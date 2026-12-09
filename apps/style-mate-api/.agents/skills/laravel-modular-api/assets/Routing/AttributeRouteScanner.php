<?php

declare(strict_types=1);

namespace App\Routing;

use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\Prefix;
use App\Routing\Attributes\Put;
use App\Routing\Attributes\RouteGroup;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use SplFileInfo;

class AttributeRouteScanner
{
    /**
     * @return list<array{controller: class-string, method: string, uri: string, http_method: string, name: ?string, middleware: list<string>, where: array<string, string>}>
     */
    public function scan(?string $module = null): array
    {
        if (! config('attribute-route.enabled', true)) {
            return [];
        }

        $routes = [];

        foreach ((array) config('attribute-route.paths', []) as $path) {
            if (! is_dir($path)) {
                continue;
            }

            foreach ($this->phpFiles($path) as $file) {
                $className = $this->className($path, $file->getPathname());

                if ($className === null || ! class_exists($className)) {
                    continue;
                }

                $reflection = new ReflectionClass($className);

                if ($reflection->isAbstract()) {
                    continue;
                }

                $routeGroup = $this->classAttribute($reflection, RouteGroup::class);

                if ($routeGroup === null || ($module !== null && strcasecmp($routeGroup->group, $module) !== 0)) {
                    continue;
                }

                $prefix = $this->classAttribute($reflection, Prefix::class)?->prefix ?? '';
                $classMiddleware = $this->middlewareAttributes($reflection->getAttributes(Middleware::class));

                foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                    if ($method->getDeclaringClass()->getName() !== $reflection->getName()) {
                        continue;
                    }

                    $methodMiddleware = $this->middlewareAttributes($method->getAttributes(Middleware::class));

                    foreach ($this->routeAttributes($method) as $route) {
                        $routes[] = [
                            'controller' => $reflection->getName(),
                            'method' => $method->getName(),
                            'uri' => $this->joinUri($prefix, $route['uri']),
                            'http_method' => $route['http_method'],
                            'name' => $route['name'],
                            'middleware' => [...$classMiddleware, ...$methodMiddleware],
                            'where' => $route['where'],
                        ];
                    }
                }
            }
        }

        usort($routes, static fn (array $left, array $right): int => [$left['http_method'], $left['uri'], $left['controller'], $left['method']]
            <=> [$right['http_method'], $right['uri'], $right['controller'], $right['method']]);

        return $routes;
    }

    /**
     * @return list<SplFileInfo>
     */
    private function phpFiles(string $path): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path));

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file;
            }
        }

        usort($files, static fn (SplFileInfo $left, SplFileInfo $right): int => $left->getPathname() <=> $right->getPathname());

        return $files;
    }

    /** @return class-string|null */
    private function className(string $basePath, string $filePath): ?string
    {
        $baseRoot = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, app_path());
        $normalizedFilePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $filePath);
        $relativePath = ltrim(substr($normalizedFilePath, strlen($baseRoot) + 1), DIRECTORY_SEPARATOR);

        if (! str_ends_with($relativePath, '.php')) {
            return null;
        }

        $relativeClass = str_replace(DIRECTORY_SEPARATOR, '\\', substr($relativePath, 0, -4));

        return app()->getNamespace().$relativeClass;
    }

    /** @template T of object @param ReflectionClass<object> $reflection @param class-string<T> $attributeClass @return T|null */
    private function classAttribute(ReflectionClass $reflection, string $attributeClass): ?object
    {
        $attribute = $reflection->getAttributes($attributeClass)[0] ?? null;

        return $attribute?->newInstance();
    }

    /** @param list<\ReflectionAttribute> $attributes @return list<string> */
    private function middlewareAttributes(array $attributes): array
    {
        $middleware = [];

        foreach ($attributes as $attribute) {
            $value = $attribute->newInstance()->middleware;
            $middleware = [...$middleware, ...(is_array($value) ? $value : [$value])];
        }

        return array_values(array_filter($middleware, 'is_string'));
    }

    /** @return list<array{http_method: string, uri: string, name: ?string, where: array<string, string>}> */
    private function routeAttributes(ReflectionMethod $method): array
    {
        $routeAttributes = [
            Get::class => 'GET',
            Post::class => 'POST',
            Put::class => 'PUT',
            Patch::class => 'PATCH',
            Delete::class => 'DELETE',
        ];
        $routes = [];

        foreach ($routeAttributes as $attributeClass => $httpMethod) {
            foreach ($method->getAttributes($attributeClass) as $attribute) {
                $route = $attribute->newInstance();
                $routes[] = [
                    'http_method' => $httpMethod,
                    'uri' => $route->uri,
                    'name' => $route->name,
                    'where' => property_exists($route, 'where') ? $route->where : [],
                ];
            }
        }

        return $routes;
    }

    private function joinUri(string $prefix, string $uri): string
    {
        return trim(trim($prefix, '/').'/'.trim($uri, '/'), '/');
    }
}
