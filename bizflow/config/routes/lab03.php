<?php

/*
 * Что это: Маршрут в формате PHP (ЛР 3).
 * Что делает: Описывает адрес /version в PHP-конфигурации — пример настройки маршрута кодом.
 */

declare(strict_types=1);

// Маршрут, описанный PHP-конфигурацией (ЛР 3)

use App\Controller\HealthController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add('version', '/version')
        ->controller([HealthController::class, 'version'])
        ->methods(['GET']);
};
