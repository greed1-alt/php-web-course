<?php

/*
 * Что это: Контроллер простых страниц.
 * Что делает: Отдаёт главную страницу, страницу «О проекте» и JSON /health.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Http\View;

final class PageController
{
    public function home(Request $request): Response
    {
        return Response::html(View::page('Parsimony', '<p>Parsimony — многофункциональный задачник. Здесь — калькулятор стоимости подписки для клиентов-организаций (PHP без фреймворка: Composer, PSR-4, front controller).</p>'));
    }

    public function about(Request $request): Response
    {
        return Response::html(View::page('О проекте', '<p>Отдел продаж Parsimony: расчёт стоимости подписки на задачник. PHP ' . View::e(PHP_VERSION) . '.</p>'));
    }

    public function health(Request $request): Response
    {
        return Response::json([
            'status' => 'ok',
            'php' => PHP_VERSION,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ]);
    }
}
