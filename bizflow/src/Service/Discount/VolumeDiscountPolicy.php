<?php

/*
 * Что это: Правило «объём» (ЛР 7).
 * Что делает: Даёт 5 % от 20 мест в задачнике и 10 % от 100 мест.
 */

declare(strict_types=1);

namespace App\Service\Discount;

use App\Entity\SalesOrder;

/** Объём: чем больше мест в задачнике покупает организация, тем больше скидка. */
final readonly class VolumeDiscountPolicy implements DiscountPolicyInterface
{
    /** мест от => скидка, %; проверяется сверху вниз */
    public const array STEPS = [
        100 => 10,
        20 => 5,
    ];

    public function supports(SalesOrder $order): bool
    {
        return $order->getSeatsTotal() >= min(array_keys(self::STEPS));
    }

    public function discountPercent(SalesOrder $order): int
    {
        $seats = $order->getSeatsTotal();
        foreach (self::STEPS as $minSeats => $percent) {
            if ($seats >= $minSeats) {
                return $percent;
            }
        }

        return 0;
    }

    public function label(): string
    {
        return 'Объём: от 20 мест';
    }
}
