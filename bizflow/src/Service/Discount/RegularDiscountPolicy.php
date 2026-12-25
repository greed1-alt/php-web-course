<?php

/*
 * Что это: Правило «постоянный клиент» (ЛР 7).
 * Что делает: Даёт 5 %, если у организации уже 3 оплаченных заказа.
 */

declare(strict_types=1);

namespace App\Service\Discount;

use App\Entity\OrderStatus;
use App\Entity\SalesOrder;

/** Постоянный клиент: у организации уже есть оплаченные заказы подписок — скидка 5 %. */
final readonly class RegularDiscountPolicy implements DiscountPolicyInterface
{
    public const int MIN_PAID_ORDERS = 3;
    public const int PERCENT = 5;

    public function supports(SalesOrder $order): bool
    {
        $paid = 0;
        foreach ($order->getCustomer()->getOrders() as $previous) {
            // сам заказ не считается, учитываются только оплаченные
            if ($previous !== $order && in_array($previous->getStatus()->value, OrderStatus::revenueValues(), true)) {
                ++$paid;
            }
        }

        return $paid >= self::MIN_PAID_ORDERS;
    }

    public function discountPercent(SalesOrder $order): int
    {
        return self::PERCENT;
    }

    public function label(): string
    {
        return 'Постоянный клиент';
    }
}
