<?php

namespace App\Core;

class Router
{
    private array $routes = [];

    public function get(string $path, array|callable $handler): void
    {
        $this->routes['GET'][$path] = $handler;
    }

    public function post(string $path, array|callable $handler): void
    {
        $this->routes['POST'][$path] = $handler;
    }

    public function put(string $path, array|callable $handler): void
    {
        $this->routes['PUT'][$path] = $handler;
    }

    public function delete(string $path, array|callable $handler): void
    {
        $this->routes['DELETE'][$path] = $handler;
    }

    public function dispatch(): void
    {
        $method = Request::method();
        $uri    = Request::uri();

        $handler = $this->routes[$method][$uri] ?? null;

        if (!$handler) {
            Response::json([
                'success' => false,
                'message' => 'Route not found: ' . $method . ' ' . $uri,
            ], 404);
        }

        if (is_array($handler)) {
            [$class, $action] = $handler;
            $class::$action();
            return;
        }

        call_user_func($handler);
    }
}
