<?php

/*
 * Что это: Репозиторий заказов на MySQLi (ЛР 2).
 * Что делает: Сохраняет заказ и позиции в одной транзакции MySQLi; при ошибке откатывает.
 */

declare(strict_types=1);

namespace App\Repository\Mysqli;

use App\Domain\InvalidOrderException;
use App\Domain\OrderItem;
use App\Domain\OrderStatus;
use App\Repository\OrderRepositoryInterface;
use App\Repository\Sql;

final class MysqliOrderRepository implements OrderRepositoryInterface
{
    public function __construct(private readonly \mysqli $db)
    {
    }

    public function createWithItems(int $customerId, array $items, OrderStatus $status = OrderStatus::New): int
    {
        if ($items === []) {
            throw new InvalidOrderException('Заказ должен содержать хотя бы одну позицию.');
        }

        $this->db->begin_transaction();
        try {
            $statusValue = $status->value;
            $stmt = $this->db->prepare(Sql::ORDER_INSERT);
            $stmt->bind_param('is', $customerId, $statusValue);
            $stmt->execute();
            $orderId = (int) $this->db->insert_id;

            $insertItem = $this->db->prepare(Sql::ITEM_INSERT);
            $total = 0;
            foreach ($items as $raw) {
                $item = OrderItem::fromArray($raw); // ошибка здесь -> rollback
                // bind_param принимает переменные по ссылке, поэтому копируем в локальные
                [$title, $qty, $price] = [$item->title, $item->quantity, $item->priceCents];
                $insertItem->bind_param('isii', $orderId, $title, $qty, $price);
                $insertItem->execute();
                $total += $item->totalCents();
            }

            $setTotal = $this->db->prepare(Sql::ORDER_SET_TOTAL);
            $setTotal->bind_param('ii', $total, $orderId);
            $setTotal->execute();

            $this->db->commit();

            return $orderId;
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }
}
