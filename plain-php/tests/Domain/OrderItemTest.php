<?php

/*
 * Что это: Unit-тест позиции заказа.
 * Что делает: Проверяет правильную позицию, числа-строки из формы и отказ при пустом названии, нулевом
 *   количестве и дробной цене.
 */

declare(strict_types=1);

namespace App\Tests\Domain;

use App\Domain\InvalidOrderException;
use App\Domain\OrderItem;
use PHPUnit\Framework\TestCase;

final class OrderItemTest extends TestCase
{
    public function testValidItem(): void
    {
        $item = new OrderItem('Parsimony Team, 1 место', 2, 1500);

        self::assertSame(3000, $item->totalCents());
    }

    public function testFromFormStrings(): void
    {
        $item = OrderItem::fromArray(['title' => 'Модуль «Диаграмма Ганта»', 'quantity' => '3', 'price_cents' => '700']);

        self::assertSame(3, $item->quantity);
        self::assertSame(2100, $item->totalCents());
    }

    public function testEmptyTitleRejected(): void
    {
        $this->expectException(InvalidOrderException::class);
        new OrderItem('  ', 1, 100);
    }

    public function testZeroQuantityRejected(): void
    {
        $this->expectException(InvalidOrderException::class);
        new OrderItem('Parsimony Team, 1 место', 0, 100);
    }

    public function testNotIntegerPriceRejected(): void
    {
        $this->expectException(InvalidOrderException::class);
        OrderItem::fromArray(['title' => 'Parsimony Team, 1 место', 'quantity' => 1, 'price_cents' => '10.5']);
    }
}
