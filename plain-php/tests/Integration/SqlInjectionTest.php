<?php

/*
 * Что это: Тест защиты от SQL-инъекций.
 * Что делает: Проверяет, что строка «' OR 1=1 --» обрабатывается как обычное значение, а не как часть SQL.
 */

declare(strict_types=1);

namespace App\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProviderExternal;

/** Строка ' OR 1=1 -- должна восприниматься как обычное значение, а не как часть SQL. */
final class SqlInjectionTest extends DatabaseTestCase
{
    private const string INJECTION = "' OR 1=1 --";

    #[DataProviderExternal(DatabaseTestCase::class, 'drivers')]
    public function testInjectionInEmailFindsNothing(string $driver): void
    {
        $repos = $this->connect($driver);
        $this->newCustomer();
        $countBefore = count($repos->customers->findAll());
        self::assertGreaterThan(0, $countBefore);

        // Если бы строка подставлялась в SQL, условие 1=1 вернуло бы первого клиента.
        self::assertNull($repos->customers->findByEmail(self::INJECTION));
        self::assertNull($repos->customers->findByEmail("' OR '1'='1"));

        // Таблица не изменилась.
        self::assertCount($countBefore, $repos->customers->findAll());
    }

    #[DataProviderExternal(DatabaseTestCase::class, 'drivers')]
    public function testInjectionStringIsStoredLiterally(string $driver): void
    {
        $repos = $this->connect($driver);
        $customer = $this->newCustomer(self::INJECTION);

        self::assertSame(self::INJECTION, $repos->customers->find($customer->id)?->name);
    }
}
