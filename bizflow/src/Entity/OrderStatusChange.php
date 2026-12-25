<?php

/*
 * Что это: Сущность записи истории заказа (ЛР 12).
 * Что делает: Кто, когда и из какого статуса в какой перевёл заказ.
 */

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** История заказа (ЛР 12): кто, когда и из какого статуса в какой перевёл заказ. Записи только добавляются. */
#[ORM\Entity]
#[ORM\Table(name: 'order_status_change')]
#[ORM\Index(name: 'idx_status_change_order', columns: ['order_id', 'changed_at'])]
class OrderStatusChange
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'statusChanges')]
    #[ORM\JoinColumn(name: 'order_id', nullable: false, onDelete: 'CASCADE')]
    private SalesOrder $order;

    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $fromStatus;

    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $toStatus;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $changedBy;

    #[ORM\Column]
    private \DateTimeImmutable $changedAt;

    public function __construct(SalesOrder $order, OrderStatus $from, OrderStatus $to, ?User $changedBy)
    {
        $this->order = $order;
        $this->fromStatus = $from;
        $this->toStatus = $to;
        $this->changedBy = $changedBy;
        $this->changedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrder(): SalesOrder
    {
        return $this->order;
    }

    public function getFromStatus(): OrderStatus
    {
        return $this->fromStatus;
    }

    public function getToStatus(): OrderStatus
    {
        return $this->toStatus;
    }

    public function getChangedBy(): ?User
    {
        return $this->changedBy;
    }

    public function getChangedAt(): \DateTimeImmutable
    {
        return $this->changedAt;
    }
}
