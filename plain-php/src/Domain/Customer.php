<?php

/*
 * Что это: Модель клиента (ЛР 2).
 * Что делает: Неизменяемый объект клиента: создаётся из строки БД и превращается в массив для JSON.
 */

declare(strict_types=1);

namespace App\Domain;

final readonly class Customer
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self((int) $row['id'], (string) $row['name'], (string) $row['email'], new \DateTimeImmutable((string) $row['created_at']));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'email' => $this->email, 'created_at' => $this->createdAt->format('Y-m-d H:i:s')];
    }
}
