<?php

/*
 * Что это: Сервис экономических расчётов (ЛР 12).
 * Что делает: Считает валовую прибыль и маржу (с нулевой выручкой), экономику заказа и симулятор скидки.
 */

declare(strict_types=1);

namespace App\Service;

use App\Entity\SalesOrder;
use App\Service\Profitability\DiscountSimulation;
use App\Service\Profitability\OrderEconomics;
use App\Service\Profitability\Scenario;

/**
 * Экономические расчёты Parsimony (ЛР 12). Все суммы — целые копейки, без float.
 *
 *   Revenue      = Subtotal − Discount
 *   Gross Profit = Revenue − Cost
 *   Gross Margin = Gross Profit / Revenue × 100 %   (при Revenue = 0 — не определена, null)
 */
final readonly class ProfitabilityService
{
    public const int MAX_DISCOUNT_PERCENT = 99;

    public function grossProfit(int $revenueCents, int $costCents): int
    {
        return $revenueCents - $costCents;
    }

    /** Валовая маржа, % с двумя знаками; при нулевой выручке делить не на что — null. */
    public function grossMarginPercent(int $revenueCents, int $grossProfitCents): ?float
    {
        if ($revenueCents === 0) {
            return null;
        }

        return round($grossProfitCents * 100 / $revenueCents, 2);
    }

    /** Экономика заказа по ценам и себестоимости, сохранённым в позициях на момент заказа. */
    public function forOrder(SalesOrder $order): OrderEconomics
    {
        $cost = 0;
        foreach ($order->getItems() as $item) {
            $cost += $item->getLineCostCents();
        }
        $subtotal = $order->getSubtotalCents();
        $discount = $order->getDiscountCents();
        $revenue = $subtotal - $discount;
        $profit = $this->grossProfit($revenue, $cost);

        return new OrderEconomics($subtotal, $discount, $revenue, $cost, $profit, $this->grossMarginPercent($revenue, $profit));
    }

    /** Один сценарий: $volume единиц по цене $priceCents со скидкой $discountPercent при себестоимости $costCents за единицу. */
    public function scenario(int $volume, int $priceCents, int $costCents, int $discountPercent): Scenario
    {
        $this->assertInput($volume, $priceCents, $costCents, $discountPercent);

        $gross = $volume * $priceCents;
        $discount = intdiv($gross * $discountPercent + 50, 100); // округление до копейки, half up
        $revenue = $gross - $discount;
        $cost = $volume * $costCents;
        $profit = $this->grossProfit($revenue, $cost);

        return new Scenario($volume, $discountPercent, $gross, $discount, $revenue, $cost, $profit, $this->grossMarginPercent($revenue, $profit));
    }

    /**
     * Симулятор скидки: сценарии без скидки и со скидкой при том же объёме, и минимальный объём,
     * при котором валовая прибыль со скидкой не меньше, чем без неё:
     *   V' = ⌈ GP₀ / (P × (1 − d) − C) ⌉,  рост = V' / V − 1.
     */
    public function simulate(int $volume, int $priceCents, int $costCents, int $discountPercent): DiscountSimulation
    {
        if ($volume < 1) {
            throw new \InvalidArgumentException('Планируемый объём продаж — не меньше 1.');
        }
        $base = $this->scenario($volume, $priceCents, $costCents, 0);
        $discounted = $this->scenario($volume, $priceCents, $costCents, $discountPercent);

        // Прибыль с единицы при скидке, в сотых долях копейки — чтобы считать без дробей
        $unitProfitX100 = $priceCents * (100 - $discountPercent) - 100 * $costCents;

        if ($base->grossProfitCents <= 0) {
            // Без скидки прибыли нет — компенсировать нечего: тот же объём не хуже
            $required = $volume;
        } elseif ($unitProfitX100 <= 0) {
            // Цена со скидкой не выше себестоимости: каждая продажа в убыток, объём не поможет
            return new DiscountSimulation($base, $discounted, null, null, null);
        } else {
            $required = intdiv($base->grossProfitCents * 100 + $unitProfitX100 - 1, $unitProfitX100); // ⌈a / b⌉
        }

        return new DiscountSimulation(
            $base,
            $discounted,
            $required,
            round(($required - $volume) * 100 / $volume, 2),
            $this->scenario($required, $priceCents, $costCents, $discountPercent),
        );
    }

    private function assertInput(int $volume, int $priceCents, int $costCents, int $discountPercent): void
    {
        if ($volume < 0) {
            throw new \InvalidArgumentException('Объём продаж не может быть отрицательным.');
        }
        if ($priceCents <= 0) {
            throw new \InvalidArgumentException('Цена должна быть больше 0.');
        }
        if ($costCents < 0) {
            throw new \InvalidArgumentException('Себестоимость не может быть отрицательной.');
        }
        if ($discountPercent < 0 || $discountPercent > self::MAX_DISCOUNT_PERCENT) {
            throw new \InvalidArgumentException(sprintf('Скидка — от 0 до %d %%.', self::MAX_DISCOUNT_PERCENT));
        }
    }
}
