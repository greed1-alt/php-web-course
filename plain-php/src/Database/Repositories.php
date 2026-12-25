<?php

/*
 * Что это: Набор репозиториев одной реализации (ЛР 2).
 * Что делает: Держит вместе репозитории клиентов, заказов и отчётов на PDO или на MySQLi.
 */

declare(strict_types=1);

namespace App\Database;

use App\Repository\CustomerRepositoryInterface;
use App\Repository\OrderRepositoryInterface;
use App\Repository\ReportRepositoryInterface;

/** Набор репозиториев одной реализации (PDO или MySQLi). */
final readonly class Repositories
{
    public function __construct(
        public string $driver,
        public CustomerRepositoryInterface $customers,
        public OrderRepositoryInterface $orders,
        public ReportRepositoryInterface $reports,
    ) {
    }
}
