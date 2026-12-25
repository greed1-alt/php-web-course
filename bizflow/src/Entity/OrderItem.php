<?php

/*
 * Что это: Сущность позиции заказа (таблица order_item).
 * Что делает: Товар, количество, цена и себестоимость на момент заказа; считает сумму и себестоимость позиции.
 */

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity]
#[ORM\Table(name: 'order_item')]
class OrderItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Owning side связи SalesOrder 1:N OrderItem. Строки позиций удаляются вместе с заказом. */
    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SalesOrder $order;

    /** Связь Product 1:N OrderItem. Без каскадов: товар с продажами удалить нельзя. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['order:read'])]
    private Product $product;

    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $quantity;

    /**
     * Цена на момент заказа. Копируется из товара при создании позиции,
     * поэтому изменение цены товара не меняет старые заказы.
     */
    #[ORM\Column]
    #[Groups(['order:read'])]
    private int $unitPriceCents;

    /**
     * Себестоимость на момент заказа (ЛР 12) — тоже копия, как и цена: валовая прибыль старых заказов
     * не меняется, если себестоимость товара потом изменится. Внутреннее поле — в API не отдаётся.
     */
    #[ORM\Column(options: ['default' => 0])]
    private int $unitCostCents;

    public function __construct(SalesOrder $order, Product $product, int $quantity)
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Количество в позиции должно быть больше 0.');
        }
        $this->order = $order;
        $this->product = $product;
        $this->quantity = $quantity;
        $this->unitPriceCents = $product->getPriceCents();
        $this->unitCostCents = $product->getCostCents();
    }

    /** Тот же товар добавлен в заказ ещё раз — увеличиваем количество, цена позиции прежняя. */
    public function increaseQuantity(int $by): void
    {
        if ($by <= 0) {
            throw new \InvalidArgumentException('Количество должно быть больше 0.');
        }
        $this->quantity += $by;
    }

    public function getUnitCostCents(): int
    {
        return $this->unitCostCents;
    }

    public function getLineCostCents(): int
    {
        return $this->quantity * $this->unitCostCents;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrder(): SalesOrder
    {
        return $this->order;
    }

    public function getProduct(): Product
    {
        return $this->product;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getUnitPriceCents(): int
    {
        return $this->unitPriceCents;
    }

    #[Groups(['order:read'])]
    public function getLineTotalCents(): int
    {
        return $this->quantity * $this->unitPriceCents;
    }
}
