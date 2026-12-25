<?php

/*
 * Что это: Перечисление периода оплаты.
 * Что делает: В месяц, в год или разово; знает, сколько месяцев покрывает оплата.
 */

declare(strict_types=1);

namespace App\Entity;

/** Период оплаты тарифа или модуля Parsimony. В БД хранится строкой (VARCHAR). */
enum BillingPeriod: string
{
    case Month = 'month';
    case Year = 'year';
    case OneTime = 'once';

    public function label(): string
    {
        return match ($this) {
            self::Month => 'в месяц',
            self::Year => 'в год',
            self::OneTime => 'разово',
        };
    }

    /** Сколько месяцев покрывает оплата; для разовой услуги — null. */
    public function months(): ?int
    {
        return match ($this) {
            self::Month => 1,
            self::Year => 12,
            self::OneTime => null,
        };
    }
}
