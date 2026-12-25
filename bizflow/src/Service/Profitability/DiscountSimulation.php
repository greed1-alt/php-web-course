<?php

/*
 * Что это: Результат симулятора скидки (ЛР 12).
 * Что делает: Сценарии без скидки и со скидкой и минимальный объём продаж, при котором прибыль не падает.
 */

declare(strict_types=1);

namespace App\Service\Profitability;

/**
 * Сравнение «без скидки» и «со скидкой» при том же объёме продаж
 * и минимальный объём, при котором скидка не уменьшает валовую прибыль.
 */
final readonly class DiscountSimulation
{
    public function __construct(
        public Scenario $withoutDiscount,
        public Scenario $withDiscount,
        /** Минимальный объём со скидкой для той же валовой прибыли; null — недостижимо (цена со скидкой ≤ себестоимости). */
        public ?int $requiredVolume,
        /** Нужный рост объёма, %; null — недостижимо. */
        public ?float $requiredGrowthPercent,
        /** Тот же расчёт при требуемом объёме: прибыль не ниже исходной. */
        public ?Scenario $atRequiredVolume,
    ) {
    }

    public function isCompensable(): bool
    {
        return $this->requiredVolume !== null;
    }
}
