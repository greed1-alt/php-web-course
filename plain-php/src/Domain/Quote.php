<?php

/*
 * Что это: Результат расчёта стоимости.
 * Что делает: Неизменяемый объект: количество мест, цена, скидка и итог.
 */

declare(strict_types=1);

namespace App\Domain;

/** Результат расчёта стоимости (неизменяемый объект). */
final readonly class Quote
{
    public function __construct(
        public int $quantity,
        public Money $price,
        public int $discountPercent,
        public Money $subtotal,
        public Money $discountAmount,
        public Money $total,
        public \DateTimeImmutable $calculatedAt,
    ) {
    }
}
