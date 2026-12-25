<?php

/*
 * Что это: Данные формы товара (ЛР 6).
 * Что делает: Поля товара с правилами проверки; создаёт новый товар или переносит изменения в существующий.
 */

declare(strict_types=1);

namespace App\Form\Model;

use App\Entity\BillingPeriod;
use App\Entity\Product;
use Symfony\Component\Validator\Constraints as Assert;

/** DTO формы товара. Суммы — в копейках; MoneyType показывает их в рублях (divisor 100). */
final class ProductData
{
    #[Assert\NotBlank(message: 'Укажите название.')]
    #[Assert\Length(max: 150)]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'Укажите артикул.')]
    #[Assert\Regex(pattern: '/^[A-Z]{2}-\d{3}$/', message: 'Артикул в формате AB-123.')]
    public ?string $sku = null;

    #[Assert\NotNull(message: 'Укажите себестоимость.')]
    #[Assert\PositiveOrZero(message: 'Себестоимость не может быть отрицательной.')]
    public int|float|null $costCents = null;

    #[Assert\NotNull(message: 'Укажите цену.')]
    #[Assert\Positive(message: 'Цена должна быть больше 0.')]
    public int|float|null $priceCents = null;

    public bool $active = true;

    /** Пусто — товар не зависит от числа мест (модуль, услуга). */
    #[Assert\Positive(message: 'Мест должно быть больше 0.')]
    public ?int $seats = null;

    #[Assert\NotNull(message: 'Укажите период оплаты.')]
    public ?BillingPeriod $billingPeriod = BillingPeriod::OneTime;

    public static function fromProduct(Product $product): self
    {
        $data = new self();
        $data->name = $product->getName();
        $data->sku = $product->getSku();
        $data->costCents = $product->getCostCents();
        $data->priceCents = $product->getPriceCents();
        $data->active = $product->isActive();
        $data->seats = $product->getSeats();
        $data->billingPeriod = $product->getBillingPeriod();

        return $data;
    }

    public function toNewProduct(): Product
    {
        return new Product(
            (string) $this->name,
            (string) $this->sku,
            $this->cents($this->costCents),
            $this->cents($this->priceCents),
            $this->active,
            seats: $this->seats,
            billingPeriod: $this->billingPeriod ?? BillingPeriod::OneTime,
        );
    }

    public function applyTo(Product $product): void
    {
        $product->update((string) $this->name, (string) $this->sku, $this->cents($this->costCents), $this->cents($this->priceCents), $this->active);
        $product->changePlan($this->seats, $this->billingPeriod ?? BillingPeriod::OneTime);
    }

    private function cents(int|float|null $value): int
    {
        return (int) round((float) $value);
    }
}
