<?php

/*
 * Что это: Перечисление статусов заказа (ЛР 2).
 * Что делает: Задаёт допустимые статусы заказа подписки.
 */

declare(strict_types=1);

namespace App\Domain;

enum OrderStatus: string
{
    case New = 'new';
    case Paid = 'paid';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
