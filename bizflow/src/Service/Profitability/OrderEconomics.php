<?php

/*
 * Что это: Экономика заказа (ЛР 12).
 * Что делает: Сумма позиций, скидка, выручка, себестоимость, валовая прибыль и маржа.
 */

declare(strict_types=1);

namespace App\Service\Profitability;

/** Экономика одного заказа. Суммы — в копейках; маржа — в процентах, null при нулевой выручке. */
final readonly class OrderEconomics
{
    public function __construct(
        public int $subtotalCents,
        public int $discountCents,
        public int $revenueCents,
        public int $costCents,
        public int $grossProfitCents,
        public ?float $grossMarginPercent,
    ) {
    }
}
