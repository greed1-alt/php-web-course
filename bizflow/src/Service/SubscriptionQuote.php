<?php

/*
 * Что это: Результат калькулятора подписки.
 * Что делает: Тариф, места, срок, цена места, сумма, скидка, итог и подсказка.
 */

declare(strict_types=1);

namespace App\Service;

/** Результат расчёта подписки. Все суммы — в копейках. */
final readonly class SubscriptionQuote
{
    public function __construct(
        public string $plan,
        public string $planTitle,
        public int $seats,
        public int $months,
        public int $seatPerMonthCents,
        public int $subtotalCents,
        public int $discountCents,
        public int $totalCents,
        public ?PlanSuggestion $suggestion,
    ) {
    }
}
