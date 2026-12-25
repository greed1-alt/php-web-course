<?php

/*
 * Что это: Unit-тест правила «объём» (ЛР 7).
 * Что делает: Скидка в зависимости от числа мест; модули места не добавляют.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Service\Discount;

use App\Entity\BillingPeriod;
use App\Entity\Product;
use App\Service\Discount\VolumeDiscountPolicy;
use App\Tests\Support\OrderFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('discounts')]
final class VolumeDiscountPolicyTest extends TestCase
{
    /** @return iterable<string, array{int, bool, int}> пакеты Business по 10 мест, подходит ли, скидка */
    public static function seats(): iterable
    {
        yield '10 мест — без скидки' => [1, false, 0];
        yield '20 мест — 5 %' => [2, true, 5];
        yield '90 мест — 5 %' => [9, true, 5];
        yield '100 мест — 10 %' => [10, true, 10];
        yield '300 мест — 10 %' => [30, true, 10];
    }

    #[DataProvider('seats')]
    public function testDiscountDependsOnSeats(int $packs, bool $supports, int $percent): void
    {
        $order = OrderFactory::order($packs);
        $policy = new VolumeDiscountPolicy();

        self::assertSame($supports, $policy->supports($order));
        if ($supports) {
            self::assertSame($percent, $policy->discountPercent($order));
        }
    }

    public function testModulesDoNotAddSeats(): void
    {
        $order = OrderFactory::order(1); // 10 мест
        $order->addItem(new Product('Модуль «Диаграмма Ганта»', 'GA-005', 460_000, 700_000, billingPeriod: BillingPeriod::Year), 50);

        self::assertFalse((new VolumeDiscountPolicy())->supports($order));
    }
}
