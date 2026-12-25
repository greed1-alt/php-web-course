<?php

/*
 * Что это: Фабрика подключений к MySQL (ЛР 2).
 * Что делает: Создаёт подключение PDO или MySQLi с режимом исключений и кодировкой utf8mb4.
 */

declare(strict_types=1);

namespace App\Database;

use App\Config\DbConfig;

final class ConnectionFactory
{
    public static function pdo(DbConfig $config): \PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config->host, $config->port, $config->name);

        return new \PDO($dsn, $config->user, $config->password, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,       // ошибки -> исключения
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,               // настоящие prepared statements на сервере
        ]);
    }

    public static function mysqli(DbConfig $config): \mysqli
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); // ошибки -> mysqli_sql_exception
        $db = new \mysqli($config->host, $config->user, $config->password, $config->name, $config->port);
        $db->set_charset('utf8mb4');

        return $db;
    }
}
