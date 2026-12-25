<?php

/*
 * Что это: Исключение API с кодом ответа (ЛР 8).
 * Что делает: Переносит код (400, 409, 422…), текст и ошибки по полям в единый формат ответа.
 */

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Ошибка API в формате problem details:
 * {"type": "...", "title": "...", "status": 422, "detail": "...", "errors": [{"field": "...", "message": "..."}]}.
 */
final class ApiProblemException extends HttpException
{
    /**
     * @param list<array{field: string, message: string}> $errors
     */
    public function __construct(
        int $status,
        string $detail,
        public readonly array $errors = [],
        public readonly string $type = 'about:blank',
        array $headers = [],
    ) {
        parent::__construct($status, $detail, null, $headers);
    }

    /** @param list<array{field: string, message: string}> $errors */
    public static function validation(array $errors, string $detail = 'Данные не прошли проверку.'): self
    {
        return new self(422, $detail, $errors, '/api/problems/validation-error');
    }

    /** @param list<array{field: string, message: string}> $errors */
    public static function badRequest(string $detail, array $errors = []): self
    {
        return new self(400, $detail, $errors, '/api/problems/bad-request');
    }

    public static function conflict(string $detail, string $field = ''): self
    {
        return new self(409, $detail, $field === '' ? [] : [['field' => $field, 'message' => $detail]], '/api/problems/conflict');
    }
}
