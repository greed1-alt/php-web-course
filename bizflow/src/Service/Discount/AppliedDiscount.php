<?php

/*
 * Что это: Сработавшая скидка (ЛР 7).
 * Что делает: Название правила и процент.
 */

declare(strict_types=1);

namespace App\Service\Discount;

/** Одна сработавшая скидка: какое правило и сколько процентов. */
final readonly class AppliedDiscount
{
    public function __construct(
        public string $label,
        public int $percent,
    ) {
    }
}
