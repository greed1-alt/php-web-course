<?php

/*
 * Что это: Объект настроек подключения к БД.
 * Что делает: Хранит хост, порт, имя базы, пользователя и пароль; пароль не попадает в var_dump и stack trace.
 */

declare(strict_types=1);

namespace App\Config;

/** Параметры подключения к БД. Пароль не попадает в var_dump и stack trace. */
final readonly class DbConfig
{
    public function __construct(
        public string $driver,
        public string $host,
        public int $port,
        public string $name,
        public string $user,
        #[\SensitiveParameter] public string $password,
    ) {
    }

    /** @param array<string, string> $env */
    public static function fromArray(array $env): self
    {
        return new self(
            strtolower($env['DB_DRIVER'] ?? 'pdo'),
            $env['DB_HOST'] ?? '127.0.0.1',
            (int) ($env['DB_PORT'] ?? 3306),
            $env['DB_NAME'] ?? 'bizflow',
            $env['DB_USER'] ?? 'root',
            $env['DB_PASSWORD'] ?? '',
        );
    }

    public function withDriver(string $driver): self
    {
        return new self($driver, $this->host, $this->port, $this->name, $this->user, $this->password);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['driver' => $this->driver, 'host' => $this->host, 'name' => $this->name, 'password' => '***'];
    }
}
