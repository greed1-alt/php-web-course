<?php

/*
 * Что это: Интеграционный тест транзакции заказа.
 * Что делает: Проверяет, что заказ с позициями сохраняется целиком, а при ошибке в позиции не сохраняется
 *   ничего.
 */

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\InvalidOrderException;
use PHPUnit\Framework\Attributes\DataProviderExternal;

final class OrderTransactionTest extends DatabaseTestCase
{
    #[DataProviderExternal(DatabaseTestCase::class, 'drivers')]
    public function testOrderWithItemsIsCommitted(string $driver): void
    {
        $repos = $this->connect($driver);
        $customer = $this->newCustomer();

        $orderId = $repos->orders->createWithItems($customer->id, [
            ['title' => 'Parsimony Team, 1 место', 'quantity' => 2, 'price_cents' => 1500],
            ['title' => 'Модуль «Диаграмма Ганта»', 'quantity' => 1, 'price_cents' => 700],
        ]);

        self::assertGreaterThan(0, $orderId);
        self::assertSame(1, $repos->reports->customerOrderCount($customer->id));
        self::assertSame(3700, $repos->reports->customerOrderTotal($customer->id)); // 2*1500 + 700
    }

    #[DataProviderExternal(DatabaseTestCase::class, 'drivers')]
    public function testInvalidItemRollsBackWholeOrder(string $driver): void
    {
        $repos = $this->connect($driver);
        $customer = $this->newCustomer();

        try {
            $repos->orders->createWithItems($customer->id, [
                ['title' => 'Parsimony Team, 1 место', 'quantity' => 2, 'price_cents' => 1500],
                ['title' => 'Позиция с ошибкой', 'quantity' => 0, 'price_cents' => 700], // ошибка
            ]);
            self::fail('Ожидалось исключение InvalidOrderException.');
        } catch (InvalidOrderException) {
        }

        // Заказ уже был вставлен до ошибки, но rollback его отменил.
        self::assertSame(0, $repos->reports->customerOrderCount($customer->id));
    }
}
