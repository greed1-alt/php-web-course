<?php

/*
 * Что это: Сущность товара (таблица product).
 * Что делает: Тариф, модуль или услуга: себестоимость, цена, активность, число мест и период оплаты; считает
 *   цену места в месяц.
 */

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ProductRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Table(name: 'product')]
#[ORM\UniqueConstraint(name: 'uniq_product_sku', columns: ['sku'])]
class Product
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['product:read', 'order:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    #[Groups(['product:read', 'order:read'])]
    private string $name;

    #[ORM\Column(length: 32)]
    #[Groups(['product:read', 'order:read'])]
    private string $sku;

    /** Себестоимость, копейки (INT, не FLOAT). */
    #[ORM\Column]
    private int $costCents;

    /** Текущая цена продажи, копейки. */
    #[ORM\Column]
    #[Groups(['product:read'])]
    private int $priceCents;

    /** Вместо удаления товар снимается с продажи: старые позиции заказов на него ссылаются. */
    #[ORM\Column]
    #[Groups(['product:read'])]
    private bool $active;

    /** Сколько мест (пользователей) входит в тариф; null — товар не зависит от числа мест. */
    #[ORM\Column(nullable: true)]
    #[Groups(['product:read'])]
    private ?int $seats = null;

    #[ORM\Column(length: 8, enumType: BillingPeriod::class)]
    #[Groups(['product:read'])]
    private BillingPeriod $billingPeriod;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $name,
        string $sku,
        int $costCents,
        int $priceCents,
        bool $active = true,
        ?\DateTimeImmutable $createdAt = null,
        ?int $seats = null,
        BillingPeriod $billingPeriod = BillingPeriod::OneTime,
    ) {
        if ($costCents < 0 || $priceCents <= 0) {
            throw new \InvalidArgumentException('Себестоимость не может быть отрицательной, цена должна быть больше 0.');
        }
        $this->name = $name;
        $this->sku = $sku;
        $this->costCents = $costCents;
        $this->priceCents = $priceCents;
        $this->active = $active;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
        $this->changePlan($seats, $billingPeriod);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function getCostCents(): int
    {
        return $this->costCents;
    }

    public function getPriceCents(): int
    {
        return $this->priceCents;
    }

    /** Изменение карточки товара менеджером. */
    public function update(string $name, string $sku, int $costCents, int $priceCents, bool $active): void
    {
        if ($costCents < 0 || $priceCents <= 0) {
            throw new \InvalidArgumentException('Себестоимость не может быть отрицательной, цена должна быть больше 0.');
        }
        $this->name = $name;
        $this->sku = $sku;
        $this->costCents = $costCents;
        $this->priceCents = $priceCents;
        $this->active = $active;
    }

    public function changePrice(int $priceCents): void
    {
        if ($priceCents <= 0) {
            throw new \InvalidArgumentException('Цена должна быть больше 0.');
        }
        $this->priceCents = $priceCents;
    }

    public function getMarginCents(): int
    {
        return $this->priceCents - $this->costCents;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function deactivate(): void
    {
        $this->active = false;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getSeats(): ?int
    {
        return $this->seats;
    }

    public function getBillingPeriod(): BillingPeriod
    {
        return $this->billingPeriod;
    }

    /** Условия тарифа: сколько мест и за какой период. */
    public function changePlan(?int $seats, BillingPeriod $billingPeriod): void
    {
        if ($seats !== null && $seats < 1) {
            throw new \InvalidArgumentException('Мест в тарифе должно быть не меньше одного.');
        }
        $this->seats = $seats;
        $this->billingPeriod = $billingPeriod;
    }

    /** Цена одного места в месяц, коп.: Business на 10 мест за 10 000 ₽ в год — 83,33 ₽; null — если не применимо. */
    #[Groups(['product:read'])]
    public function getSeatPerMonthCents(): ?int
    {
        $months = $this->billingPeriod->months();
        if ($this->seats === null || $months === null) {
            return null;
        }

        return (int) round($this->priceCents / ($this->seats * $months));
    }
}
