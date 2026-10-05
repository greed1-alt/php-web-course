<?php

declare(strict_types=1);

use App\Controller\PageController;
use App\Controller\QuoteController;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Http\View;
use App\Service\QuoteCalculator;

require dirname(__DIR__) . '/vendor/autoload.php';

// Единая точка входа (front controller): все запросы проходят здесь.
try {
    $pages = new PageController();
    $router = new Router();
    $router->get('/', $pages->home(...));
    $router->get('/about', $pages->about(...));
    $router->get('/health', $pages->health(...));
    $router->get('/quote', new QuoteController(new QuoteCalculator()));

    $response = $router->dispatch(Request::fromGlobals());
} catch (\Throwable $e) {
    error_log((string) $e); // детали только в лог, пользователю не показываем
    $response = Response::html(View::page('500 Internal Server Error', '<p>Внутренняя ошибка сервера.</p>'), 500);
}

$response->send();
