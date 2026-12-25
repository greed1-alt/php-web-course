<?php

/*
 * Что это: Параметры списка API (ЛР 8).
 * Что делает: Проверяет page, limit (1–100), search, sort и status из адреса; неверное значение — ошибка 400.
 */

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpFoundation\Request;

/** Параметры списка: ?page=1&limit=20&search=…&sort=-createdAt&status=… с проверкой. */
final readonly class ListQuery
{
    public const int DEFAULT_LIMIT = 20;
    public const int MAX_LIMIT = 100;
    public const int SEARCH_MAX = 100;

    private function __construct(
        public int $page,
        public int $limit,
        public string $search,
        /** Поле сортировки без знака */
        public string $sortField,
        /** ASC или DESC */
        public string $sortDirection,
        public ?string $status,
    ) {
    }

    /**
     * @param list<string> $sortFields разрешённые поля; «-поле» — по убыванию
     * @param list<string> $statuses   разрешённые значения ?status=; пусто — параметр не поддерживается
     *
     * @throws ApiProblemException 400, если какой-то параметр неверный
     */
    public static function fromRequest(Request $request, array $sortFields, string $defaultSort, array $statuses = []): self
    {
        $q = $request->query;
        $errors = [];

        $page = self::int($q->get('page', '1'), 1, PHP_INT_MAX);
        if ($page === null) {
            $errors[] = ['field' => 'page', 'message' => 'page — целое число от 1.'];
        }

        $limit = self::int($q->get('limit', (string) self::DEFAULT_LIMIT), 1, self::MAX_LIMIT);
        if ($limit === null) {
            $errors[] = ['field' => 'limit', 'message' => sprintf('limit — целое число от 1 до %d.', self::MAX_LIMIT)];
        }

        $search = $q->get('search', '');
        if (!is_string($search) || mb_strlen($search) > self::SEARCH_MAX) {
            $errors[] = ['field' => 'search', 'message' => sprintf('search — строка не длиннее %d символов.', self::SEARCH_MAX)];
            $search = '';
        }

        $sort = $q->get('sort', $defaultSort);
        $field = is_string($sort) ? ltrim($sort, '-') : '';
        if (!in_array($field, $sortFields, true)) {
            $errors[] = ['field' => 'sort', 'message' => 'sort — одно из: ' . implode(', ', $sortFields) . ' (с «-» — по убыванию).'];
        }

        $status = $q->get('status');
        if ($status !== null && ($statuses === [] || !in_array($status, $statuses, true))) {
            $errors[] = ['field' => 'status', 'message' => $statuses === []
                ? 'Параметр status здесь не поддерживается.'
                : 'status — одно из: ' . implode(', ', $statuses) . '.'];
        }

        if ($errors !== []) {
            throw ApiProblemException::badRequest('Некорректные параметры запроса.', $errors);
        }

        return new self(
            page: (int) $page,
            limit: (int) $limit,
            search: trim($search),
            sortField: $field,
            sortDirection: is_string($sort) && str_starts_with($sort, '-') ? 'DESC' : 'ASC',
            status: $status,
        );
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }

    /** @return array{page: int, limit: int, total: int} */
    public function meta(int $total): array
    {
        return ['page' => $this->page, 'limit' => $this->limit, 'total' => $total];
    }

    private static function int(mixed $value, int $min, int $max): ?int
    {
        $int = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]) : false;

        return $int === false ? null : $int;
    }
}
