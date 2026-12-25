<?php

/*
 * Что это: Репозиторий заказов на PDO (ЛР 2).
 * Что делает: Сохраняет заказ и позиции в одной транзакции; при ошибке откатывает всё.
 */

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Domain\InvalidOrderException;
use App\Domain\OrderItem;
use App\Domain\OrderStatus;
use App\Repository\OrderRepositoryInterface;
use App\Repository\Sql;

final class PdoOrderRepository implements OrderRepositoryInterface
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function createWithItems(int $customerId, array $items, OrderStatus $status = OrderStatus::New): int
    {
        if ($items === []) {
            throw new InvalidOrderException('Заказ должен содержать хотя бы одну позицию.');
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(Sql::ORDER_INSERT)->execute([$customerId, $status->value]);
            $orderId = (int) $this->pdo->lastInsertId();

            $insertItem = $this->pdo->prepare(Sql::ITEM_INSERT);
            $total = 0;
            foreach ($items as $raw) {
                $item = OrderItem::fromArray($raw); // ошибка здесь -> rollback
                $insertItem->execute([$orderId, $item->title, $item->quantity, $item->priceCents]);
                $total += $item->totalCents();
            }

            $this->pdo->prepare(Sql::ORDER_SET_TOTAL)->execute([$total, $orderId]);
            $this->pdo->commit();

            return $orderId;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
