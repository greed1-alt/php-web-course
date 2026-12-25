<?php

/*
 * Что это: Фабрика заказов для unit-тестов (ЛР 7).
 * Что делает: Быстро создаёт клиента, тариф Business и заказ без базы данных.
 */

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\BillingPeriod;
use App\Entity\Customer;
use App\Entity\OrderStatus;
use App\Entity\Product;
use App\Entity\SalesOrder;

/** Заказы для unit-тестов без базы данных. */
final class OrderFactory
{
    public static function customer(string $email = 'client@example.com'): Customer
    {
        return (new Customer())->setName('ООО «Тест»')->setEmail($email);
    }

    /** Тариф Business: 10 мест на год, 10 000 ₽. */
    public static function business(): Product
    {
        return new Product('Parsimony Business — 10 мест на год', 'PB-001', 650_000, 1_000_000, seats: 10, billingPeriod: BillingPeriod::Year);
    }

    /** Заказ на $businessPacks тарифов Business (по 10 мест). */
    public static function order(int $businessPacks = 1, ?Customer $customer = null, OrderStatus $status = OrderStatus::New): SalesOrder
    {
        $order = new SalesOrder($customer ?? self::customer(), $status);
        if ($businessPacks > 0) {
            $order->addItem(self::business(), $businessPacks);
        }

        return $order;
    }
}
