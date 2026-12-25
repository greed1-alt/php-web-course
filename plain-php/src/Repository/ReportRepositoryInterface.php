<?php

/*
 * Что это: Интерфейс отчётных запросов (ЛР 2).
 * Что делает: Контракт отчётов: заказы клиента, количество и сумма, клиенты без заказов, топ клиентов.
 */

declare(strict_types=1);

namespace App\Repository;

/** Отчётные SQL-запросы; одинаковые запросы реализованы через PDO и MySQLi. */
interface ReportRepositoryInterface
{
    /** @return list<array<string, mixed>> */
    public function customerOrders(int $customerId): array;

    public function customerOrderCount(int $customerId): int;

    public function customerOrderTotal(int $customerId): int;

    /** @return list<array<string, mixed>> */
    public function customersWithoutOrders(): array;

    /** @return list<array<string, mixed>> */
    public function topCustomers(int $limit = 5): array;
}
