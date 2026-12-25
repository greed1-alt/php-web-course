<?php

/*
 * Что это: Unit-тест сущности заказа (ЛР 5).
 * Что делает: Связь позиций с заказом, сумма, сохранение цены, удаление позиции и проверка количества.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Customer;
use App\Entity\OrderStatus;
use App\Entity\Product;
use App\Entity\SalesOrder;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

/** Unit-тесты доменной модели: без БД и без ядра Symfony. */
#[Group('pricing')]
final class SalesOrderTest extends TestCase
{
    public function testAddItemLinksBothSides(): void
    {
        $order = new SalesOrder($this->customer());
        $item = $order->addItem($this->product(1500), 2);

        self::assertSame($order, $item->getOrder());
        self::assertCount(1, $order->getItems());
        self::assertTrue($order->getCustomer()->getOrders()->contains($order));
    }

    public function testTotalIsSumOfLines(): void
    {
        $order = new SalesOrder($this->customer(), OrderStatus::Paid);
        $order->addItem($this->product(1500, 'MS-1'), 2);  // 3000
        $order->addItem($this->product(700, 'MP-1'), 3);   // 2100

        self::assertSame(5100, $order->getTotalCents());
    }

    public function testItemKeepsPriceAfterProductPriceChange(): void
    {
        $product = $this->product(1000);
        $item = (new SalesOrder($this->customer()))->addItem($product, 1);

        $product->changePrice(1200);

        self::assertSame(1000, $item->getUnitPriceCents()); // история цены сохранена
        self::assertSame(1200, $product->getPriceCents());
    }

    public function testRemoveItem(): void
    {
        $order = new SalesOrder($this->customer());
        $item = $order->addItem($this->product(1000), 1);
        $order->addItem($this->product(500, 'X-2'), 1);

        $order->removeItem($item);

        self::assertCount(1, $order->getItems());
        self::assertSame(500, $order->getTotalCents());
    }

    public function testNonPositiveQuantityRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new SalesOrder($this->customer()))->addItem($this->product(1000), 0);
    }

    public function testProductMarginAndInvalidPrice(): void
    {
        self::assertSame(400, (new Product('Модуль «Диаграмма Ганта»', 'GA-1', 600, 1000))->getMarginCents());

        $this->expectException(\InvalidArgumentException::class);
        new Product('Модуль «Диаграмма Ганта»', 'GA-2', 600, 0);
    }

    public function testNewOrderHasStatusNewAndDates(): void
    {
        $order = new SalesOrder($this->customer());

        self::assertSame(OrderStatus::New, $order->getStatus());
        self::assertEquals($order->getCreatedAt(), $order->getUpdatedAt());
    }

    private function customer(): Customer
    {
        return (new Customer())->setName('Тест Тестов')->setEmail('test@example.com');
    }

    private function product(int $priceCents, string $sku = 'MS-1'): Product
    {
        return new Product('Товар ' . $sku, $sku, intdiv($priceCents, 2), $priceCents);
    }
}
