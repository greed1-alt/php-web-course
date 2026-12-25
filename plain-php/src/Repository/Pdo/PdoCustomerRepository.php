<?php

/*
 * Что это: Репозиторий клиентов на PDO (ЛР 2).
 * Что делает: Создаёт, читает, изменяет и удаляет клиентов подготовленными запросами PDO.
 */

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Domain\Customer;
use App\Domain\DuplicateEmailException;
use App\Repository\CustomerRepositoryInterface;
use App\Repository\Sql;

final class PdoCustomerRepository implements CustomerRepositoryInterface
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function find(int $id): ?Customer
    {
        $stmt = $this->pdo->prepare(Sql::CUSTOMER_FIND);
        $stmt->bindValue(1, $id, \PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();

        return $row ? Customer::fromRow($row) : null;
    }

    public function findAll(): array
    {
        return array_map(Customer::fromRow(...), $this->pdo->query(Sql::CUSTOMER_ALL)->fetchAll());
    }

    public function findByEmail(string $email): ?Customer
    {
        $stmt = $this->pdo->prepare(Sql::CUSTOMER_BY_EMAIL);
        $stmt->execute([$email]); // значение передаётся отдельно от текста SQL
        $row = $stmt->fetch();

        return $row ? Customer::fromRow($row) : null;
    }

    public function create(string $name, string $email): Customer
    {
        try {
            $this->pdo->prepare(Sql::CUSTOMER_INSERT)->execute([$name, $email]);
        } catch (\PDOException $e) {
            throw $this->duplicate($e) ?? $e;
        }

        return $this->find((int) $this->pdo->lastInsertId())
            ?? throw new \RuntimeException('Клиент не найден после создания.');
    }

    public function update(int $id, string $name, string $email): bool
    {
        try {
            $stmt = $this->pdo->prepare(Sql::CUSTOMER_UPDATE);
            $stmt->execute([$name, $email, $id]);
        } catch (\PDOException $e) {
            throw $this->duplicate($e) ?? $e;
        }

        return $stmt->rowCount() > 0;
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare(Sql::CUSTOMER_DELETE);
        $stmt->execute([$id]);

        return $stmt->rowCount() > 0;
    }

    private function duplicate(\PDOException $e): ?DuplicateEmailException
    {
        return ($e->errorInfo[1] ?? null) === Sql::DUPLICATE_KEY
            ? new DuplicateEmailException('Клиент с таким email уже существует.', 0, $e)
            : null;
    }
}
