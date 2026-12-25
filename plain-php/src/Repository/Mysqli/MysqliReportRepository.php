<?php

/*
 * Что это: Отчёты на MySQLi (ЛР 2).
 * Что делает: Выполняет те же отчётные SQL-запросы через MySQLi.
 */

declare(strict_types=1);

namespace App\Repository\Mysqli;

use App\Repository\ReportRepositoryInterface;
use App\Repository\Sql;

final class MysqliReportRepository implements ReportRepositoryInterface
{
    public function __construct(private readonly \mysqli $db)
    {
    }

    public function customerOrders(int $customerId): array
    {
        return $this->select(Sql::REPORT_CUSTOMER_ORDERS, $customerId)->fetch_all(MYSQLI_ASSOC);
    }

    public function customerOrderCount(int $customerId): int
    {
        return (int) $this->select(Sql::REPORT_ORDER_COUNT, $customerId)->fetch_row()[0];
    }

    public function customerOrderTotal(int $customerId): int
    {
        return (int) $this->select(Sql::REPORT_ORDER_TOTAL, $customerId)->fetch_row()[0];
    }

    public function customersWithoutOrders(): array
    {
        return $this->db->query(Sql::REPORT_WITHOUT_ORDERS)->fetch_all(MYSQLI_ASSOC);
    }

    public function topCustomers(int $limit = 5): array
    {
        return $this->select(Sql::REPORT_TOP, $limit)->fetch_all(MYSQLI_ASSOC);
    }

    /** Выполняет запрос с одним целочисленным параметром. */
    private function select(string $sql, int $param): \mysqli_result
    {
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $param);
        $stmt->execute();

        return $stmt->get_result();
    }
}
