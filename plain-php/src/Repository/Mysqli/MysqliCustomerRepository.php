<?php

/*
 * Что это: Репозиторий клиентов на MySQLi (ЛР 2).
 * Что делает: Та же работа с клиентами, что у PDO-версии, через подготовленные запросы MySQLi.
 */

declare(strict_types=1);

namespace App\Repository\Mysqli;

use App\Domain\Customer;
use App\Domain\DuplicateEmailException;
use App\Repository\CustomerRepositoryInterface;
use App\Repository\Sql;

final class MysqliCustomerRepository implements CustomerRepositoryInterface
{
    public function __construct(private readonly \mysqli $db)
    {
    }

    public function find(int $id): ?Customer
    {
        $stmt = $this->db->prepare(Sql::CUSTOMER_FIND);
        $stmt->bind_param('i', $id); // i = integer
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        return $row ? Customer::fromRow($row) : null;
    }

    public function findAll(): array
    {
        return array_map(Customer::fromRow(...), $this->db->query(Sql::CUSTOMER_ALL)->fetch_all(MYSQLI_ASSOC));
    }

    public function findByEmail(string $email): ?Customer
    {
        $stmt = $this->db->prepare(Sql::CUSTOMER_BY_EMAIL);
        $stmt->bind_param('s', $email); // s = string, значение отдельно от SQL
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        return $row ? Customer::fromRow($row) : null;
    }

    public function create(string $name, string $email): Customer
    {
        try {
            $stmt = $this->db->prepare(Sql::CUSTOMER_INSERT);
            $stmt->bind_param('ss', $name, $email);
            $stmt->execute();
        } catch (\mysqli_sql_exception $e) {
            throw $this->duplicate($e) ?? $e;
        }

        return $this->find((int) $this->db->insert_id)
            ?? throw new \RuntimeException('Клиент не найден после создания.');
    }

    public function update(int $id, string $name, string $email): bool
    {
        try {
            $stmt = $this->db->prepare(Sql::CUSTOMER_UPDATE);
            $stmt->bind_param('ssi', $name, $email, $id);
            $stmt->execute();
        } catch (\mysqli_sql_exception $e) {
            throw $this->duplicate($e) ?? $e;
        }

        return $stmt->affected_rows > 0;
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare(Sql::CUSTOMER_DELETE);
        $stmt->bind_param('i', $id);
        $stmt->execute();

        return $stmt->affected_rows > 0;
    }

    private function duplicate(\mysqli_sql_exception $e): ?DuplicateEmailException
    {
        return $e->getCode() === Sql::DUPLICATE_KEY
            ? new DuplicateEmailException('Клиент с таким email уже существует.', 0, $e)
            : null;
    }
}
