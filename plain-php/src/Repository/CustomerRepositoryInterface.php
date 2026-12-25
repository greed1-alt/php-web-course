<?php

/*
 * Что это: Интерфейс репозитория клиентов (ЛР 2).
 * Что делает: Общий контракт CRUD для клиентов: его реализуют версии на PDO и на MySQLi.
 */

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Customer;

/** Общий контракт: его реализуют и PDO, и MySQLi. */
interface CustomerRepositoryInterface
{
    public function find(int $id): ?Customer;

    /** @return list<Customer> */
    public function findAll(): array;

    public function findByEmail(string $email): ?Customer;

    /** @throws \App\Domain\DuplicateEmailException */
    public function create(string $name, string $email): Customer;

    public function update(int $id, string $name, string $email): bool;

    public function delete(int $id): bool;
}
