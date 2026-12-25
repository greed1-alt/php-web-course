<?php

/*
 * Что это: Сервис скидок (ЛР 7).
 * Что делает: Складывает скидки всех подходящих правил и ручную скидку менеджера, но не больше 30 %, и
 *   записывает итог в заказ.
 */

declare(strict_types=1);

namespace App\Service;

use App\Entity\SalesOrder;
use App\Service\Discount\AppliedDiscount;
use App\Service\Discount\DiscountPolicyInterface;
use App\Service\Discount\PriceQuote;

/**
 * Итоговая скидка заказа = сумма сработавших правил + ручная скидка менеджера,
 * но не больше business.max_discount (30 %). Правила приходят из контейнера по тегу app.discount_policy.
 */
final readonly class PricingService
{
    /**
     * @param iterable<DiscountPolicyInterface> $policies
     */
    public function __construct(
        private iterable $policies,
        private int $maxDiscountPercent,
    ) {
        if ($maxDiscountPercent < 0 || $maxDiscountPercent > 100) {
            throw new \InvalidArgumentException('business.max_discount должен быть от 0 до 100.');
        }
    }

    public function maxDiscountPercent(): int
    {
        return $this->maxDiscountPercent;
    }

    /** Посчитать, ничего не меняя в заказе. */
    public function quote(SalesOrder $order): PriceQuote
    {
        $applied = [];
        foreach ($this->policies as $policy) {
            if ($policy->supports($order)) {
                $applied[] = new AppliedDiscount($policy->label(), $policy->discountPercent($order));
            }
        }
        if ($order->getManualDiscountPercent() > 0) {
            $applied[] = new AppliedDiscount('Ручная скидка менеджера', $order->getManualDiscountPercent());
        }

        $requested = array_sum(array_map(static fn (AppliedDiscount $d): int => $d->percent, $applied));
        $percent = min($requested, $this->maxDiscountPercent);
        $subtotal = $order->getSubtotalCents();
        $discount = SalesOrder::discountCents($subtotal, $percent);

        return new PriceQuote(
            applied: $applied,
            requestedPercent: $requested,
            discountPercent: $percent,
            capped: $requested > $this->maxDiscountPercent,
            subtotalCents: $subtotal,
            discountCents: $discount,
            totalCents: $subtotal - $discount,
        );
    }

    /** Посчитать и записать итоговую скидку в заказ (без flush — сохраняет вызывающий сервис). */
    public function apply(SalesOrder $order): PriceQuote
    {
        $quote = $this->quote($order);
        $order->applyDiscount($quote->discountPercent);

        return $quote;
    }
}
