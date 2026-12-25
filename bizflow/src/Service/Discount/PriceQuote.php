<?php

/*
 * Что это: Результат расчёта скидки (ЛР 7).
 * Что делает: Сработавшие правила, итоговый процент, сработал ли предел, суммы до и после скидки.
 */

declare(strict_types=1);

namespace App\Service\Discount;

/** Результат расчёта скидки заказа. Суммы — в копейках. */
final readonly class PriceQuote
{
    /**
     * @param list<AppliedDiscount> $applied сработавшие правила и ручная скидка менеджера
     */
    public function __construct(
        public array $applied,
        public int $requestedPercent,
        public int $discountPercent,
        public bool $capped,
        public int $subtotalCents,
        public int $discountCents,
        public int $totalCents,
    ) {
    }
}
