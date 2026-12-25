<?php

/*
 * Что это: Фабрика репозиториев (ЛР 2).
 * Что делает: По настройке DB_DRIVER создаёт набор репозиториев на PDO или на MySQLi.
 */

declare(strict_types=1);

namespace App\Database;

use App\Config\DbConfig;
use App\Repository\Mysqli\MysqliCustomerRepository;
use App\Repository\Mysqli\MysqliOrderRepository;
use App\Repository\Mysqli\MysqliReportRepository;
use App\Repository\Pdo\PdoCustomerRepository;
use App\Repository\Pdo\PdoOrderRepository;
use App\Repository\Pdo\PdoReportRepository;

/** Выбирает реализацию по DB_DRIVER из конфигурации. */
final class RepositoryFactory
{
    public static function create(DbConfig $config): Repositories
    {
        return match ($config->driver) {
            'pdo' => self::pdo($config),
            'mysqli' => self::mysqli($config),
            default => throw new \InvalidArgumentException('DB_DRIVER должен быть pdo или mysqli.'),
        };
    }

    private static function pdo(DbConfig $config): Repositories
    {
        $pdo = ConnectionFactory::pdo($config);

        return new Repositories('pdo', new PdoCustomerRepository($pdo), new PdoOrderRepository($pdo), new PdoReportRepository($pdo));
    }

    private static function mysqli(DbConfig $config): Repositories
    {
        $db = ConnectionFactory::mysqli($config);

        return new Repositories('mysqli', new MysqliCustomerRepository($db), new MysqliOrderRepository($db), new MysqliReportRepository($db));
    }
}
