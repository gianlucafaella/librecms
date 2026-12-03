<?php
declare(strict_types=1);

namespace GF\Core;

/** Router minimale: pattern con segnaposto {nome} (slug: a-z, 0-9, trattino). */
final class Router
{
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->add(['GET', 'HEAD'], $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add(['POST'], $pattern, $handler);
    }

    public function any(string $pattern, callable $handler): void
    {
        $this->add(['GET', 'HEAD', 'POST'], $pattern, $handler);
    }

    public function patch(string $pattern, callable $handler): void
    {
        $this->add(['PATCH'], $pattern, $handler);
    }

    public function delete(string $pattern, callable $handler): void
    {
        $this->add(['DELETE'], $pattern, $handler);
    }

    private function add(array $methods, string $pattern, callable $handler): void
    {
        $regex = preg_replace('#\{([a-z_]+)\}#', '(?P<$1>[a-z0-9][a-z0-9-]*)', rtrim($pattern, '/') ?: '/');
        $this->routes[] = [$methods, '#^' . $regex . '$#', $handler];
    }

    /** @return array{0: callable, 1: array}|null|false  null = nessuna rotta, false = metodo non ammesso */
    public function match(string $method, string $path): array|null|false
    {
        $path = rtrim($path, '/') ?: '/';
        $methodMismatch = false;
        foreach ($this->routes as [$methods, $regex, $handler]) {
            if (preg_match($regex, $path, $m)) {
                if (!in_array($method, $methods, true)) {
                    $methodMismatch = true;
                    continue;
                }
                return [$handler, array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY)];
            }
        }
        return $methodMismatch ? false : null;
    }
}
