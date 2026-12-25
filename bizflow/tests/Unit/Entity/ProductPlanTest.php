<?php

/*
 * Что это: Unit-тест условий тарифа.
 * Что делает: Цена места в месяц, период оплаты, отказ при нуле мест и подсчёт мест в заказе.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\BillingPeriod;
use App\Entity\Customer;
use App\Entity\Product;
use App\Entity\SalesOrder;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

/** Условия тарифов Parsimony: места, период оплаты, цена места в месяц. */
#[Group('pricing')]
final class ProductPlanTest extends TestCase
{
    public function testYearPlanPricePerSeatPerMonth(): void
    {
        // Business: 10 000 ₽ за 10 мест на год → 83,33 ₽ за место в месяц
        $product = new Product('Parsimony Business — 10 мест на год', 'PB-001', 650_000, 1_000_000, seats: 10, billingPeriod: BillingPeriod::Year);

        self::assertSame(10, $product->getSeats());
        self::assertSame(BillingPeriod::Year, $product->getBillingPeriod());
        self::assertSame(8_333, $product->getSeatPerMonthCents());
    }

    public function testMonthPlan(): void
    {
        $product = new Product('Parsimony Personal — 1 месяц', 'PP-013', 55_000, 90_000, seats: 1, billingPeriod: BillingPeriod::Month);

        self::assertSame(90_000, $product->getSeatPerMonthCents());
    }

    public function testServiceByDefaultIsOneTimeWithoutSeats(): void
    {
        $product = new Product('Внедрение: настройка рабочего пространства', 'ON-014', 3_000_000, 3_800_000);

        self::assertNull($product->getSeats());
        self::assertSame(BillingPeriod::OneTime, $product->getBillingPeriod());
        self::assertNull($product->getSeatPerMonthCents());
    }

    public function testZeroSeatsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Product('Parsimony Team', 'PT-9', 100, 200, seats: 0, billingPeriod: BillingPeriod::Year);
    }

    public function testOrderCountsSeats(): void
    {
        $customer = (new Customer())->setName('Анна Смирнова')->setEmail('anna@example.com');
        $order = new SalesOrder($customer);
        $order->addItem(new Product('Parsimony Business — 10 мест на год', 'PB-001', 650_000, 1_000_000, seats: 10, billingPeriod: BillingPeriod::Year), 2);
        $order->addItem(new Product('Parsimony Team — 1 место на год', 'PT-002', 280_000, 450_000, seats: 1, billingPeriod: BillingPeriod::Year), 3);
        $order->addItem(new Product('Модуль «Диаграмма Ганта»', 'GA-005', 460_000, 700_000, billingPeriod: BillingPeriod::Year), 1);

        self::assertSame(23, $order->getSeatsTotal()); // 2 × 10 + 3 × 1, модуль мест не добавляет
    }
}
