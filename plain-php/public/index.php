<?php

/*
 * Что это: Front controller — единая точка входа приложения без фреймворка.
 * Что делает: Подключает автозагрузку Composer, регистрирует маршруты и передаёт каждый запрос нужному
 *   контроллеру.
 */

declare(strict_types=1);

use App\Config\DbConfig;
use App\Config\Env;
use App\Controller\CustomerController;
use App\Controller\OrderController;
use App\Controller\PageController;
use App\Controller\QuoteController;
use App\Controller\ReportController;
use App\Database\Repositories;
use App\Database\RepositoryFactory;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Http\View;
use App\Service\QuoteCalculator;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

// Подключение к БД создаётся лениво: только когда маршрут действительно обращается к базе.
$repos = null;
$db = static function () use (&$repos, $root): Repositories {
    return $repos ??= RepositoryFactory::create(DbConfig::fromArray(Env::load($root . '/.env')));
};
$customers = static fn (): CustomerController => new CustomerController($db()->customers, $db()->reports);

// Единая точка входа (front controller): все запросы проходят здесь.
try {
    $pages = new PageController();
    $router = new Router();

    // Лабораторная 1
    $router->get('/', $pages->home(...));
    $router->get('/about', $pages->about(...));
    $router->get('/health', $pages->health(...));
    $router->get('/quote', new QuoteController(new QuoteCalculator()));

    // Лабораторная 2
    $router->get('/customers', static fn (Request $r) => $customers()->list($r));
    $router->get('/customers/{id}', static fn (Request $r, array $p) => $customers()->show($r, $p));
    $router->get('/customers/{id}/orders', static fn (Request $r, array $p) => $customers()->orders($r, $p));
    $router->post('/customers', static fn (Request $r) => $customers()->create($r));
    $router->post('/orders', static fn (Request $r) => (new OrderController($db()->orders, $db()->customers))->create($r));
    $router->get('/reports', static fn (Request $r) => (new ReportController($db()->reports, $db()->driver))->index($r));

    $response = $router->dispatch(Request::fromGlobals());
} catch (\PDOException | \mysqli_sql_exception $e) {
    // В лог — только класс и сообщение (без stack trace с аргументами, где мог бы быть пароль).
    error_log(sprintf('[DB] %s: %s', $e::class, $e->getMessage()));
    $response = Response::json(['error' => 'Ошибка базы данных. Попробуйте позже.'], 500);
} catch (\Throwable $e) {
    error_log(sprintf('[APP] %s: %s in %s:%d', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));
    $response = Response::html(View::page('500 Internal Server Error', '<p>Внутренняя ошибка сервера.</p>'), 500);
}

$response->send();
