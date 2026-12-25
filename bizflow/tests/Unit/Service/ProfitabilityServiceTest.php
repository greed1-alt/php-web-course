<?php

/*
 * Что это: Unit-тест экономических расчётов (ЛР 12).
 * Что делает: Прибыль, маржа и нулевая выручка, сценарии, нужный рост объёма, невозможная компенсация и
 *   экономика заказа.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Product;
use App\Service\ProfitabilityService;
use App\Tests\Support\OrderFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** Экономические расчёты (ЛР 12): прибыль, маржа, сценарии и компенсация скидки объёмом. */
#[Group('profitability')]
final class ProfitabilityServiceTest extends TestCase
{
    private ProfitabilityService $service;

    protected function setUp(): void
    {
        $this->service = new ProfitabilityService();
    }

    public function testGrossProfitAndMargin(): void
    {
        self::assertSame(400_00, $this->service->grossProfit(1000_00, 600_00));
        self::assertSame(40.0, $this->service->grossMarginPercent(1000_00, 400_00));
        self::assertSame(33.33, $this->service->grossMarginPercent(900_00, 300_00));
    }

    public function testMarginIsUndefinedWhenRevenueIsZero(): void
    {
        self::assertNull($this->service->grossMarginPercent(0, 0));
        self::assertNull($this->service->grossMarginPercent(0, -500));
    }

    public function testNegativeMarginWhenSoldBelowCost(): void
    {
        self::assertSame(-25.0, $this->service->grossMarginPercent(800_00, -200_00));
    }

    public function testScenarioWithDiscount(): void
    {
        // 100 мест по 1 000 ₽, себестоимость 600 ₽, скидка 10 %
        $s = $this->service->scenario(100, 1000_00, 600_00, 10);

        self::assertSame(100_000_00, $s->grossRevenueCents);
        self::assertSame(10_000_00, $s->discountCents);
        self::assertSame(90_000_00, $s->revenueCents);
        self::assertSame(60_000_00, $s->costCents);
        self::assertSame(30_000_00, $s->grossProfitCents);
        self::assertSame(33.33, $s->grossMarginPercent);
    }

    public function testDiscountIsRoundedToKopeck(): void
    {
        // 3 × 0,99 ₽ со скидкой 15 %: 297 коп. × 15 % = 44,55 → 45 коп.
        self::assertSame(45, $this->service->scenario(3, 99, 0, 15)->discountCents);
    }

    public function testZeroVolumeScenarioHasNoMargin(): void
    {
        $s = $this->service->scenario(0, 1000_00, 600_00, 10);

        self::assertSame(0, $s->revenueCents);
        self::assertNull($s->grossMarginPercent);
    }

    /** @return iterable<string, array{int, int, int, int, int, float}> объём, цена, себестоимость, скидка → нужный объём, рост % */
    public static function compensation(): iterable
    {
        yield 'маржа 40 %, скидка 10 % → +33,3 %, округление вверх до 134' => [100, 1000_00, 600_00, 10, 134, 34.0];
        yield 'тариф Team 4 500 ₽, себестоимость 2 800 ₽, скидка 15 %' => [10, 4500_00, 2800_00, 15, 17, 70.0];
        yield 'без скидки рост не нужен' => [50, 1000_00, 600_00, 0, 50, 0.0];
    }

    #[DataProvider('compensation')]
    public function testRequiredVolumeKeepsGrossProfit(int $volume, int $price, int $cost, int $discount, int $required, float $growth): void
    {
        $sim = $this->service->simulate($volume, $price, $cost, $discount);

        self::assertSame($required, $sim->requiredVolume);
        self::assertSame($growth, $sim->requiredGrowthPercent);
        // при найденном объёме прибыль не меньше исходной, а при объёме на 1 меньше — уже меньше
        self::assertGreaterThanOrEqual($sim->withoutDiscount->grossProfitCents, $sim->atRequiredVolume->grossProfitCents);
        if ($discount > 0) {
            self::assertLessThan($sim->withoutDiscount->grossProfitCents, $this->service->scenario($required - 1, $price, $cost, $discount)->grossProfitCents);
        }
    }

    public function testCompensationImpossibleWhenDiscountedPriceBelowCost(): void
    {
        // 1 000 ₽ − 10 % = 900 ₽ < себестоимости 950 ₽
        $sim = $this->service->simulate(100, 1000_00, 950_00, 10);

        self::assertFalse($sim->isCompensable());
        self::assertNull($sim->requiredVolume);
        self::assertNull($sim->requiredGrowthPercent);
        self::assertLessThan(0, $sim->withDiscount->grossProfitCents);
    }

    public function testDiscountScenarioComparedToBase(): void
    {
        $sim = $this->service->simulate(100, 1000_00, 600_00, 10);

        self::assertSame(0, $sim->withoutDiscount->discountCents);
        self::assertSame(40_000_00, $sim->withoutDiscount->grossProfitCents);
        self::assertSame(40.0, $sim->withoutDiscount->grossMarginPercent);
        self::assertSame(30_000_00, $sim->withDiscount->grossProfitCents);
    }

    /** @return iterable<string, array{int, int, int, int}> */
    public static function invalidInput(): iterable
    {
        yield 'нулевой объём' => [0, 1000_00, 600_00, 10];
        yield 'нулевая цена' => [10, 0, 600_00, 10];
        yield 'отрицательная себестоимость' => [10, 1000_00, -1, 10];
        yield 'скидка 100 %' => [10, 1000_00, 600_00, 100];
        yield 'отрицательная скидка' => [10, 1000_00, 600_00, -5];
    }

    #[DataProvider('invalidInput')]
    public function testInvalidInputRejected(int $volume, int $price, int $cost, int $discount): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->simulate($volume, $price, $cost, $discount);
    }

    public function testOrderEconomicsUseHistoricalCost(): void
    {
        $product = new Product('Parsimony Team — 1 место на год', 'PT-002', 2800_00, 4500_00);
        $order = OrderFactory::order(0);
        $order->addItem($product, 2);
        $order->applyDiscount(10);
        $product->changePrice(5000_00); // потом подорожал — на старый заказ не влияет

        $e = $this->service->forOrder($order);

        self::assertSame(9000_00, $e->subtotalCents);
        self::assertSame(900_00, $e->discountCents);
        self::assertSame(8100_00, $e->revenueCents);
        self::assertSame(5600_00, $e->costCents);
        self::assertSame(2500_00, $e->grossProfitCents);
        self::assertSame(30.86, $e->grossMarginPercent);
    }

    public function testEmptyOrderHasNoMargin(): void
    {
        self::assertNull($this->service->forOrder(OrderFactory::order(0))->grossMarginPercent);
    }
}
