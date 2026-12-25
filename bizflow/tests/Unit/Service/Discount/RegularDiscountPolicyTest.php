<?php

/*
 * Что это: Unit-тест правила «постоянный клиент» (ЛР 7).
 * Что делает: Скидка после 3 оплаченных заказов; отменённые и сам заказ не считаются.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Service\Discount;

use App\Entity\OrderStatus;
use App\Service\Discount\RegularDiscountPolicy;
use App\Tests\Support\OrderFactory;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('discounts')]
final class RegularDiscountPolicyTest extends TestCase
{
    public function testCustomerWithThreePaidOrdersGetsFivePercent(): void
    {
        $customer = OrderFactory::customer();
        OrderFactory::order(1, $customer, OrderStatus::Paid);
        OrderFactory::order(1, $customer, OrderStatus::Shipped);
        OrderFactory::order(1, $customer, OrderStatus::Completed);
        $order = OrderFactory::order(1, $customer);

        $policy = new RegularDiscountPolicy();

        self::assertTrue($policy->supports($order));
        self::assertSame(5, $policy->discountPercent($order));
    }

    public function testTwoPaidOrdersAreNotEnough(): void
    {
        $customer = OrderFactory::customer();
        OrderFactory::order(1, $customer, OrderStatus::Paid);
        OrderFactory::order(1, $customer, OrderStatus::Completed);

        self::assertFalse((new RegularDiscountPolicy())->supports(OrderFactory::order(1, $customer)));
    }

    public function testCancelledAndUnpaidOrdersAreNotCounted(): void
    {
        $customer = OrderFactory::customer();
        OrderFactory::order(1, $customer, OrderStatus::Cancelled);
        OrderFactory::order(1, $customer, OrderStatus::Cancelled);
        OrderFactory::order(1, $customer, OrderStatus::New);
        OrderFactory::order(1, $customer, OrderStatus::Confirmed);

        self::assertFalse((new RegularDiscountPolicy())->supports(OrderFactory::order(1, $customer)));
    }

    public function testOrderItselfIsNotCounted(): void
    {
        $customer = OrderFactory::customer();
        OrderFactory::order(1, $customer, OrderStatus::Paid);
        OrderFactory::order(1, $customer, OrderStatus::Paid);
        $order = OrderFactory::order(1, $customer, OrderStatus::Paid); // третий оплаченный — это он сам

        self::assertFalse((new RegularDiscountPolicy())->supports($order));
    }
}
