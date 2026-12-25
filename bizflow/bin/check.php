<?php

/*
 * Что это: Скрипт полной проверки проекта — composer check (ЛР 12).
 * Что делает: По очереди запускает composer validate и audit, линтеры, проверку схемы, маршрутов и все тесты,
 *   печатает сводку; код 0 — только если всё прошло.
 */

declare(strict_types=1);

/*
 * Полная проверка проекта Parsimony (ЛР 12): `composer check`.
 * Запускает все автоматические проверки по очереди и в конце печатает сводку.
 * Код возврата 0 — только если прошли все; иначе 1 (подходит как шлюз для CI и deploy).
 *
 * Подключение в composer.json:
 *   "scripts": { "check": "@php bin/check.php" },
 *   "config":  { "process-timeout": 0 }
 */

$root = dirname(__DIR__);
chdir($root);

$php = escapeshellarg(PHP_BINARY);
// Composer передаёт путь к себе в COMPOSER_BINARY, когда запускает скрипты; иначе — composer из PATH
$composer = getenv('COMPOSER_BINARY') ? $php . ' ' . escapeshellarg((string) getenv('COMPOSER_BINARY')) : 'composer';
$console = $php . ' bin/console';

$checks = [
    'composer validate' => "$composer validate --no-check-publish",
    'composer audit' => "$composer audit --no-interaction",
    'about' => "$console about",
    'lint:yaml' => "$console lint:yaml config --parse-tags",
    'lint:twig' => "$console lint:twig templates",
    'lint:container' => "$console lint:container",
    'doctrine:schema:validate' => "$console doctrine:schema:validate",
    'debug:router' => "$console debug:router",
    'phpunit' => $php . ' ' . escapeshellarg('bin/phpunit'),
];

$results = [];
foreach ($checks as $name => $command) {
    echo PHP_EOL, "=== $name", PHP_EOL, "> $command", PHP_EOL;
    $started = microtime(true);
    passthru($command, $code);
    $results[$name] = [$code, microtime(true) - $started];
}

echo PHP_EOL, '=== Итог', PHP_EOL;
$failed = 0;
foreach ($results as $name => [$code, $seconds]) {
    printf("  %-26s %s  (%.1f с)%s", $name, $code === 0 ? 'OK  ' : 'FAIL', $seconds, PHP_EOL);
    $failed += $code === 0 ? 0 : 1;
}
echo PHP_EOL, $failed === 0 ? 'Все проверки пройдены.' : "Не пройдено проверок: $failed.", PHP_EOL;

exit($failed === 0 ? 0 : 1);
