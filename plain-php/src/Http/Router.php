<?php

/*
 * Что это: Маршрутизатор.
 * Что делает: Сопоставляет метод и адрес запроса с обработчиком, выделяет параметры вроде {id}; нет маршрута —
 *   404.
 */

declare(strict_types=1);

namespace App\Http;

final class Router
{
    /** @var list<array{string, string, callable}> [метод, regex, обработчик] */
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function dispatch(Request $request): Response
    {
        foreach ($this->routes as [$method, $regex, $handler]) {
            if ($method === $request->method && preg_match($regex, $request->path, $m)) {
                // именованные параметры маршрута, например ['id' => '5']
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);

                return $handler($request, $params);
            }
        }

        return Response::html(View::page('404 Not Found', '<p>Страница не найдена.</p>'), 404);
    }

    /** "/customers/{id}" превращается в "#^/customers/(?P<id>\d+)$#" */
    private function add(string $method, string $path, callable $handler): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>\d+)', $path) . '$#';
        $this->routes[] = [$method, $regex, $handler];
    }
}
