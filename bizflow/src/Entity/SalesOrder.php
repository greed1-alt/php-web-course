<?php

/*
 * Что это: Сущность заказа подписки (таблица sales_order).
 * Что делает: Клиент, номер, статус, позиции, скидка, автор и история статусов; считает сумму позиций, скидку
 *   и итог.
 */

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SalesOrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/** Заказ. Класс назван SalesOrder, потому что ORDER — зарезервированное слово SQL. */
#[ORM\Entity(repositoryClass: SalesOrderRepository::class)]
#[ORM\Table(name: 'sales_order')]
#[ORM\Index(name: 'idx_order_status_created', columns: ['status', 'created_at'])]
#[ORM\Index(name: 'idx_order_created', columns: ['created_at'])]
#[ORM\HasLifecycleCallbacks]
class SalesOrder
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['order:read'])]
    private ?int $id = null;

    /** Владеющая (owning) сторона связи Customer 1:N SalesOrder: здесь хранится customer_id. */
    #[ORM\ManyToOne(inversedBy: 'orders')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['order:read'])]
    private Customer $customer;

    /** Номер для клиента, например PRS-2026-7KQ4MZ (см. OrderNumberGenerator). */
    #[ORM\Column(length: 20, unique: true, nullable: true)]
    #[Groups(['order:read'])]
    private ?string $number = null;

    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    #[Groups(['order:read'])]
    private OrderStatus $status;

    /**
     * Итоговая скидка заказа, %. Её считает PricingService (правила + ручная скидка, не больше business.max_discount)
     * и сохраняет в заказе: если правила потом изменятся, сумма старого заказа не поменяется.
     */
    #[ORM\Column(options: ['default' => 0])]
    #[Groups(['order:read'])]
    private int $discountPercent = 0;

    /** Ручная скидка менеджера, % — одна из слагаемых итоговой скидки. */
    #[ORM\Column(options: ['default' => 0])]
    private int $manualDiscountPercent = 0;

    /** Кто оформил заказ. При удалении пользователя заказ остаётся, поле становится NULL. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy = null;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private \DateTimeImmutable $updatedAt;

    /**
     * Позиции принадлежат заказу: cascade persist сохраняет их вместе с заказом,
     * orphanRemoval удаляет позицию, убранную из коллекции.
     *
     * @var Collection<int, OrderItem>
     */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    #[Groups(['order:read'])]
    private Collection $items;

    /**
     * История смены статусов (ЛР 12). Сохраняется вместе с заказом (cascade persist).
     *
     * @var Collection<int, OrderStatusChange>
     */
    #[ORM\OneToMany(targetEntity: OrderStatusChange::class, mappedBy: 'order', cascade: ['persist'])]
    #[ORM\OrderBy(['changedAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $statusChanges;

    public function __construct(
        Customer $customer,
        OrderStatus $status = OrderStatus::New,
        ?\DateTimeImmutable $createdAt = null,
        ?User $createdBy = null,
    ) {
        $this->customer = $customer;
        $this->createdBy = $createdBy;
        $this->status = $status;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
        $this->items = new ArrayCollection();
        $this->statusChanges = new ArrayCollection();
        $customer->addOrder($this);
    }

    /** Doctrine вызывает перед UPDATE. */
    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    public function getNumber(): ?string
    {
        return $this->number;
    }

    /** Номер присваивается один раз при оформлении. */
    public function assignNumber(string $number): void
    {
        if ($this->number !== null) {
            throw new \LogicException('Номер заказа уже присвоен.');
        }
        $this->number = $number;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    /**
     * Низкоуровневая смена статуса. Правила переходов проверяет OrderService::changeStatus(),
     * поэтому контроллеры вызывают только его.
     *
     * @internal
     */
    public function changeStatus(OrderStatus $status): void
    {
        $this->status = $status;
    }

    /** Запись в историю делает OrderService вместе со сменой статуса. */
    public function recordStatusChange(OrderStatus $from, OrderStatus $to, ?User $by): OrderStatusChange
    {
        $change = new OrderStatusChange($this, $from, $to, $by);
        $this->statusChanges->add($change);

        return $change;
    }

    /** @return Collection<int, OrderStatusChange> */
    public function getStatusChanges(): Collection
    {
        return $this->statusChanges;
    }

    /** Позиция с этим товаром, если он уже есть в заказе. */
    public function findItemFor(Product $product): ?OrderItem
    {
        foreach ($this->items as $item) {
            if ($item->getProduct() === $product) {
                return $item;
            }
        }

        return null;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function getDiscountPercent(): int
    {
        return $this->discountPercent;
    }

    /** Записать итоговую скидку (вызывает PricingService). Ограничение 30 % — забота PricingService, здесь только 0–100. */
    public function applyDiscount(int $percent): void
    {
        self::assertPercent($percent);
        $this->discountPercent = $percent;
    }

    public function getManualDiscountPercent(): int
    {
        return $this->manualDiscountPercent;
    }

    public function changeManualDiscount(int $percent): void
    {
        self::assertPercent($percent);
        $this->manualDiscountPercent = $percent;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @return Collection<int, OrderItem> */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function addItem(Product $product, int $quantity): OrderItem
    {
        $item = new OrderItem($this, $product, $quantity);
        $this->items->add($item);

        return $item;
    }

    public function removeItem(OrderItem $item): void
    {
        $this->items->removeElement($item); // orphanRemoval удалит строку из БД при flush
    }

    /** Сколько мест в задачнике покрывает заказ: количество × мест в тарифе; модули и услуги мест не добавляют. */
    #[Groups(['order:read'])]
    public function getSeatsTotal(): int
    {
        $seats = 0;
        foreach ($this->items as $item) {
            $seats += $item->getQuantity() * ($item->getProduct()->getSeats() ?? 0);
        }

        return $seats;
    }

    /** Сумма позиций без скидки. */
    #[Groups(['order:read'])]
    public function getSubtotalCents(): int
    {
        $total = 0;
        foreach ($this->items as $item) {
            $total += $item->getLineTotalCents();
        }

        return $total;
    }

    #[Groups(['order:read'])]
    public function getDiscountCents(): int
    {
        return self::discountCents($this->getSubtotalCents(), $this->discountPercent);
    }

    /** Скидка с округлением до копейки (half up), целочисленно. */
    public static function discountCents(int $subtotalCents, int $percent): int
    {
        return intdiv($subtotalCents * $percent + 50, 100);
    }

    private static function assertPercent(int $percent): void
    {
        if ($percent < 0 || $percent > 100) {
            throw new \InvalidArgumentException('Скидка должна быть от 0 до 100 %.');
        }
    }

    #[Groups(['order:read'])]
    public function getTotalCents(): int
    {
        return $this->getSubtotalCents() - $this->getDiscountCents();
    }
}
