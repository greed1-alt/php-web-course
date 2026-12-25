<?php

/*
 * Что это: Начальная загрузка тестов (стандартный файл).
 * Что делает: Подключает автозагрузку Composer и переменные окружения из .env перед запуском PHPUnit.
 */

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
