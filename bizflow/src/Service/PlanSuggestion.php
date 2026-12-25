<?php

/*
 * Что это: Подсказка калькулятора.
 * Что делает: Какой тариф выгоднее, на сколько мест и сколько можно сэкономить.
 */

declare(strict_types=1);

namespace App\Service;

/** Подсказка «выгоднее взять другой тариф». Суммы — в копейках. */
final readonly class PlanSuggestion
{
    public function __construct(
        public string $plan,
        public string $planTitle,
        public int $seats,
        public int $totalCents,
        public int $savingCents,
    ) {
    }
}
