<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Http\View;

final class PageController
{
    public function home(Request $request): Response
    {
        return Response::html(View::page('Plain PHP', '<p>Учебное приложение без фреймворка: Composer, PSR-4, front controller.</p>'));
    }

    public function about(Request $request): Response
    {
        return Response::html(View::page('О проекте', '<p>Лабораторная работа 1. PHP ' . View::e(PHP_VERSION) . '.</p>'));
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
