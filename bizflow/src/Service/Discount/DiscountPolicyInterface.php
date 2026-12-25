<?php

/*
 * Что это: Интерфейс правила скидки (ЛР 7).
 * Что делает: Каждое правило говорит, подходит ли оно к заказу и какую скидку даёт.
 */

declare(strict_types=1);

namespace App\Service\Discount;

use App\Entity\SalesOrder;

/**
 * Правило автоматической скидки на заказ подписки.
 * Все реализации получают тег app.discount_policy (см. _instanceof в config/services.yaml)
 * и попадают в PricingService списком.
 */
interface DiscountPolicyInterface
{
    /** Подходит ли правило к заказу. */
    public function supports(SalesOrder $order): bool;

    /** Скидка в процентах, которую правило даёт заказу (вызывается, только если supports() === true). */
    public function discountPercent(SalesOrder $order): int;

    /** Название для страницы заказа: «Постоянный клиент», «VIP-клиент»… */
    public function label(): string;
}
