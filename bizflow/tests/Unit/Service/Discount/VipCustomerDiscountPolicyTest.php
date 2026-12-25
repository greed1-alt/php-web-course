<?php

/*
 * Что это: Unit-тест правила «VIP-клиент» (ЛР 7).
 * Что делает: Скидка VIP, email без учёта регистра, обычный клиент без скидки.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Service\Discount;

use App\Service\Discount\VipCustomerDiscountPolicy;
use App\Tests\Support\OrderFactory;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('discounts')]
final class VipCustomerDiscountPolicyTest extends TestCase
{
    public function testVipCustomerGetsConfiguredDiscount(): void
    {
        $policy = new VipCustomerDiscountPolicy(['anna@example.com'], 15);
        $order = OrderFactory::order(1, OrderFactory::customer('anna@example.com'));

        self::assertTrue($policy->supports($order));
        self::assertSame(15, $policy->discountPercent($order));
    }

    public function testEmailIsComparedCaseInsensitive(): void
    {
        $policy = new VipCustomerDiscountPolicy(['Anna@Example.com'], 15);

        self::assertTrue($policy->supports(OrderFactory::order(1, OrderFactory::customer('anna@EXAMPLE.com'))));
    }

    public function testOtherCustomerIsNotVip(): void
    {
        $policy = new VipCustomerDiscountPolicy(['anna@example.com'], 15);

        self::assertFalse($policy->supports(OrderFactory::order(1, OrderFactory::customer('petr@example.com'))));
    }

    public function testInvalidPercentRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new VipCustomerDiscountPolicy([], 150);
    }
}
