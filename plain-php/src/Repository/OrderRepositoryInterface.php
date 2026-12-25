<?php

/*
 * Что это: Интерфейс репозитория заказов (ЛР 2).
 * Что делает: Контракт создания заказа вместе с позициями в одной транзакции.
 */

declare(strict_types=1);

namespace App\Repository;

use App\Domain\OrderStatus;

interface OrderRepositoryInterface
{
    /**
     * Создаёт заказ и все позиции в ОДНОЙ транзакции. Возвращает id заказа.
     *
     * @param list<mixed> $items массивы с ключами title, quantity, price_cents
     */
    public function createWithItems(int $customerId, array $items, OrderStatus $status = OrderStatus::New): int;
}
