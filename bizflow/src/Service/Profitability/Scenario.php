<?php

/*
 * Что это: Сценарий симулятора (ЛР 12).
 * Что делает: Выручка, скидка, себестоимость, прибыль и маржа при заданных объёме и скидке.
 */

declare(strict_types=1);

namespace App\Service\Profitability;

/** Один сценарий симулятора скидки. Суммы — в копейках. */
final readonly class Scenario
{
    public function __construct(
        public int $volume,
        public int $discountPercent,
        public int $grossRevenueCents,
        public int $discountCents,
        public int $revenueCents,
        public int $costCents,
        public int $grossProfitCents,
        public ?float $grossMarginPercent,
    ) {
    }
}
