<?php

/*
 * Что это: Unit-тест PricingService (ЛР 7).
 * Что делает: Сумма сработавших правил и предел 30 %; правила заменены stub-объектами.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\Discount\DiscountPolicyInterface;
use App\Service\PricingService;
use App\Tests\Support\OrderFactory;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

/** Политики заменены stub'ами: проверяется только логика PricingService — сумма правил и предел. */
#[Group('pricing')]
#[Group('discounts')]
final class PricingServiceTest extends TestCase
{
    public function testNoPoliciesNoDiscount(): void
    {
        $quote = (new PricingService([], 30))->quote(OrderFactory::order());

        self::assertSame(0, $quote->discountPercent);
        self::assertSame(1_000_000, $quote->totalCents);
    }

    public function testOnlySupportedPoliciesAreSummed(): void
    {
        $pricing = new PricingService([
            $this->policy(true, 5, 'Постоянный клиент'),
            $this->policy(false, 15, 'VIP-клиент'),
            $this->policy(true, 10, 'Объём'),
        ], 30);

        $quote = $pricing->quote(OrderFactory::order());

        self::assertSame(15, $quote->discountPercent);
        self::assertSame(['Постоянный клиент', 'Объём'], array_map(static fn ($d) => $d->label, $quote->applied));
        self::assertFalse($quote->capped);
        self::assertSame(150_000, $quote->discountCents);
        self::assertSame(850_000, $quote->totalCents);
    }

    public function testDiscountIsCappedByMaxDiscount(): void
    {
        $order = OrderFactory::order();
        $order->changeManualDiscount(20);
        $pricing = new PricingService([$this->policy(true, 15, 'VIP-клиент'), $this->policy(true, 10, 'Объём')], 30);

        $quote = $pricing->quote($order);

        self::assertSame(45, $quote->requestedPercent); // 15 + 10 + 20 ручная
        self::assertSame(30, $quote->discountPercent);
        self::assertTrue($quote->capped);
    }

    public function testApplyWritesDiscountToOrder(): void
    {
        $order = OrderFactory::order();
        (new PricingService([$this->policy(true, 5, 'Постоянный клиент')], 30))->apply($order);

        self::assertSame(5, $order->getDiscountPercent());
        self::assertSame(950_000, $order->getTotalCents());
    }

    public function testQuoteDoesNotChangeOrder(): void
    {
        $order = OrderFactory::order();
        (new PricingService([$this->policy(true, 5, 'Постоянный клиент')], 30))->quote($order);

        self::assertSame(0, $order->getDiscountPercent());
    }

    public function testInvalidLimitRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new PricingService([], 120);
    }

    private function policy(bool $supports, int $percent, string $label): DiscountPolicyInterface
    {
        $policy = $this->createStub(DiscountPolicyInterface::class);
        $policy->method('supports')->willReturn($supports);
        $policy->method('discountPercent')->willReturn($percent);
        $policy->method('label')->willReturn($label);

        return $policy;
    }
}
