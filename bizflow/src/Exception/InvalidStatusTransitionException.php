<?php

/*
 * Что это: Исключение «запрещённый переход статуса» (ЛР 7).
 * Что делает: Бросается OrderService, например при попытке completed → new.
 */

declare(strict_types=1);

namespace App\Exception;

use App\Entity\OrderStatus;

/** Запрещённый переход статуса заказа, например completed → new. */
final class InvalidStatusTransitionException extends \DomainException
{
    public function __construct(
        public readonly OrderStatus $from,
        public readonly OrderStatus $to,
    ) {
        parent::__construct(sprintf('Нельзя перевести заказ из статуса «%s» в «%s».', $from->label(), $to->label()));
    }
}
