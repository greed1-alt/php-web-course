<?php

/*
 * Что это: Перечисление статусов заказа (ЛР 7).
 * Что делает: Шесть статусов заказа подписки, их названия, разрешённые переходы и статусы, учитываемые в
 *   выручке.
 */

declare(strict_types=1);

namespace App\Entity;

/**
 * Статус заказа подписки Parsimony. В БД хранится строковым значением (VARCHAR).
 *
 * Жизненный цикл: new → confirmed → paid → shipped (доступ к задачнику выдан) → completed.
 * Отменить можно только новый или подтверждённый заказ. Переходы выполняет OrderService.
 */
enum OrderStatus: string
{
    case New = 'new';
    case Confirmed = 'confirmed';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Новый',
            self::Confirmed => 'Подтверждён',
            self::Paid => 'Оплачен',
            self::Shipped => 'Доступ выдан',
            self::Completed => 'Выполнен',
            self::Cancelled => 'Отменён',
        };
    }

    /**
     * Куда можно перейти из этого статуса. Всё, чего нет в списке, запрещено:
     * например, completed → new и cancelled → paid.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::New => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Paid, self::Cancelled],
            self::Paid => [self::Shipped],
            self::Shipped => [self::Completed],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /** Из конечного статуса переходов нет. */
    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /**
     * Статусы, которые учитываются в выручке: деньги получены.
     *
     * @return list<string>
     */
    public static function revenueValues(): array
    {
        return [self::Paid->value, self::Shipped->value, self::Completed->value];
    }
}
