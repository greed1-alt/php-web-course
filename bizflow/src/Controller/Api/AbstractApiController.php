<?php

/*
 * Что это: Базовый контроллер REST API (ЛР 8).
 * Что делает: Строит ответы через View FOSRestBundle с группами сериализации и формат списка {data, meta}.
 */

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\ApiProblemException;
use FOS\RestBundle\Context\Context;
use FOS\RestBundle\Controller\AbstractFOSRestController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Общая часть контроллеров /api. Ответ строится через FOSRestBundle View:
 * данные + код + группы сериализации, а ViewHandler сериализует их в JSON (формат выбирает format_listener).
 */
abstract class AbstractApiController extends AbstractFOSRestController
{
    /**
     * @param list<string>          $groups  группы сериализации: что из сущности попадает в ответ
     * @param array<string, string> $headers
     */
    protected function respond(mixed $data, int $status, array $groups, array $headers = []): Response
    {
        $view = $this->view($data, $status, $headers);
        $view->setContext((new Context())->setGroups($groups));

        return $this->handleView($view);
    }

    /**
     * Список в формате {"data": [...], "meta": {"page": 1, "limit": 20, "total": 0}}.
     *
     * @param list<object>                            $items
     * @param array{page: int, limit: int, total: int} $meta
     * @param list<string>                            $groups
     */
    protected function respondList(array $items, array $meta, array $groups): Response
    {
        return $this->respond(['data' => $items, 'meta' => $meta], Response::HTTP_OK, $groups);
    }

    protected function notFound(string $detail): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_NOT_FOUND, $detail, [], '/api/problems/not-found');
    }
}
