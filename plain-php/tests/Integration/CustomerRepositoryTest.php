<?php

/*
 * Что это: Интеграционный тест репозитория клиентов.
 * Что делает: Проверяет CRUD на настоящей БД, отказ при повторном email и попадание нового клиента в отчёт
 *   «без заказов».
 */

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\DuplicateEmailException;
use PHPUnit\Framework\Attributes\DataProviderExternal;

final class CustomerRepositoryTest extends DatabaseTestCase
{
    #[DataProviderExternal(DatabaseTestCase::class, 'drivers')]
    public function testCrud(string $driver): void
    {
        $repos = $this->connect($driver);
        $customer = $this->newCustomer('Иван');

        self::assertSame('Иван', $repos->customers->find($customer->id)?->name);
        self::assertSame($customer->id, $repos->customers->findByEmail($customer->email)?->id);

        self::assertTrue($repos->customers->update($customer->id, 'Пётр', $customer->email));
        self::assertSame('Пётр', $repos->customers->find($customer->id)?->name);

        self::assertTrue($repos->customers->delete($customer->id));
        self::assertNull($repos->customers->find($customer->id));
    }

    #[DataProviderExternal(DatabaseTestCase::class, 'drivers')]
    public function testDuplicateEmailRejected(string $driver): void
    {
        $repos = $this->connect($driver);
        $customer = $this->newCustomer();

        $this->expectException(DuplicateEmailException::class);
        $repos->customers->create('Двойник', $customer->email);
    }

    #[DataProviderExternal(DatabaseTestCase::class, 'drivers')]
    public function testNewCustomerIsInWithoutOrdersReport(string $driver): void
    {
        $repos = $this->connect($driver);
        $customer = $this->newCustomer();

        $ids = array_map(static fn (array $row) => (int) $row['id'], $repos->reports->customersWithoutOrders());
        self::assertContains($customer->id, $ids);
    }
}
