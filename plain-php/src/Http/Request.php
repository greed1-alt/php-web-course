<?php

/*
 * Что это: Обёртка над HTTP-запросом.
 * Что делает: Даёт метод, путь, параметры адреса и тела запроса вместо прямой работы с $_GET и $_POST.
 */

declare(strict_types=1);

namespace App\Http;

/** Обёртка над суперглобальными массивами. */
final readonly class Request
{
    /**
     * @param array<string, mixed> $query параметры адресной строки
     * @param array<string, mixed> $body  тело POST (форма или JSON)
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $query,
        public array $body = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = rtrim($path, '/') ?: '/';

        $body = $_POST;
        if (str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
            $data = json_decode((string) file_get_contents('php://input'), true);
            $body = is_array($data) ? $data : [];
        }

        return new self(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path, $_GET, $body);
    }

    public function get(string $key): ?string
    {
        $value = $this->query[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    public function input(string $key): mixed
    {
        return $this->body[$key] ?? null;
    }
}
