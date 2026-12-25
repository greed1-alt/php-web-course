<?php

/*
 * Что это: Отчёты на PDO (ЛР 2).
 * Что делает: Выполняет отчётные SQL-запросы через PDO.
 */

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Repository\ReportRepositoryInterface;
use App\Repository\Sql;

final class PdoReportRepository implements ReportRepositoryInterface
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function customerOrders(int $customerId): array
    {
        $stmt = $this->pdo->prepare(Sql::REPORT_CUSTOMER_ORDERS);
        $stmt->execute([$customerId]);

        return $stmt->fetchAll();
    }

    public function customerOrderCount(int $customerId): int
    {
        $stmt = $this->pdo->prepare(Sql::REPORT_ORDER_COUNT);
        $stmt->execute([$customerId]);

        return (int) $stmt->fetchColumn();
    }

    public function customerOrderTotal(int $customerId): int
    {
        $stmt = $this->pdo->prepare(Sql::REPORT_ORDER_TOTAL);
        $stmt->execute([$customerId]);

        return (int) $stmt->fetchColumn();
    }

    public function customersWithoutOrders(): array
    {
        return $this->pdo->query(Sql::REPORT_WITHOUT_ORDERS)->fetchAll();
    }

    public function topCustomers(int $limit = 5): array
    {
        $stmt = $this->pdo->prepare(Sql::REPORT_TOP);
        $stmt->bindValue(1, $limit, \PDO::PARAM_INT); // LIMIT тоже через параметр
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
