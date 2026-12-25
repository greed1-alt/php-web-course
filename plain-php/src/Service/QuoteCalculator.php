<?php

/*
 * Что это: Сервис расчёта стоимости подписки.
 * Что делает: Считает места × цену за место − скидку в копейках с округлением; про HTTP ничего не знает.
 */

declare(strict_types=1);

namespace App\Service;

use App\Domain\InvalidQuoteException;
use App\Domain\Money;
use App\Domain\Quote;

/** Бизнес-логика расчёта стоимости. Не знает ничего про HTTP. */
final class QuoteCalculator
{
    public const int MAX_DISCOUNT = 50;

    public function calculate(int $quantity, Money $price, int $discountPercent): Quote
    {
        if ($quantity <= 0) {
            throw new InvalidQuoteException('Количество должно быть больше 0.');
        }
        if ($price->kopecks <= 0) {
            throw new InvalidQuoteException('Цена должна быть больше 0.');
        }
        if ($discountPercent < 0 || $discountPercent > self::MAX_DISCOUNT) {
            throw new InvalidQuoteException('Скидка должна быть от 0 до 50%.');
        }

        $subtotal = $price->multiply($quantity);
        $discountAmount = $subtotal->percent($discountPercent);
        $total = $subtotal->subtract($discountAmount);

        return new Quote(
            $quantity,
            $price,
            $discountPercent,
            $subtotal,
            $discountAmount,
            $total,
            new \DateTimeImmutable(),
        );
    }
}
