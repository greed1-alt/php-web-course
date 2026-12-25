<?php

/*
 * Что это: База интеграционных тестов (ЛР 2).
 * Что делает: Подключается к тестовой MySQL из .env и запускает каждый тест дважды — через PDO и через MySQLi.
 */

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Config\DbConfig;
use App\Config\Env;
use App\Database\Repositories;
use App\Database\RepositoryFactory;
use App\Domain\Customer;
use PHPUnit\Framework\TestCase;

/**
 * Базовый класс интеграционных тестов: работают с настоящей MySQL из .env.
 * Каждый тест запускается дважды — через PDO и через MySQLi.
 * Созданные тестом клиенты удаляются (заказы удаляются каскадно).
 */
abstract class DatabaseTestCase extends TestCase
{
    protected ?Repositories $repos = null;

    /** @var list<int> */
    private array $createdIds = [];

    /** @return iterable<string, array{string}> */
    public static function drivers(): iterable
    {
        yield 'PDO' => ['pdo'];
        yield 'MySQLi' => ['mysqli'];
    }

    protected function connect(string $driver): Repositories
    {
        $file = dirname(__DIR__, 2) . '/.env';
        if (!is_file($file)) {
            self::markTestSkipped('Нет файла .env — интеграционные тесты с БД пропущены.');
        }
        if (!extension_loaded($driver === 'pdo' ? 'pdo_mysql' : 'mysqli')) {
            self::markTestSkipped("Расширение для драйвера $driver не включено.");
        }

        try {
            return $this->repos = RepositoryFactory::create(DbConfig::fromArray(Env::load($file))->withDriver($driver));
        } catch (\PDOException | \mysqli_sql_exception $e) {
            self::markTestSkipped('MySQL недоступна: ' . $e->getMessage());
        }
    }

    protected function newCustomer(string $name = 'Тестовый клиент'): Customer
    {
        $customer = $this->repos->customers->create($name, 'test_' . bin2hex(random_bytes(6)) . '@example.com');
        $this->createdIds[] = $customer->id;

        return $customer;
    }

    protected function tearDown(): void
    {
        foreach ($this->createdIds as $id) {
            $this->repos?->customers->delete($id);
        }
        $this->createdIds = [];
    }
}
