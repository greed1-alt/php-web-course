<?php

/*
 * Что это: Сервис каталога (ЛР 7).
 * Что делает: Создаёт и изменяет товары и проверяет уникальность артикула вместо контроллера.
 */

declare(strict_types=1);

namespace App\Service;

use App\Entity\Product;
use App\Form\Model\ProductData;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;

/** Изменение каталога тарифов и услуг: раньше это делал ProductController напрямую через EntityManager. */
final readonly class ProductService
{
    public function __construct(
        private ProductRepository $products,
        private EntityManagerInterface $em,
    ) {
    }

    public function create(ProductData $data): Product
    {
        $product = $data->toNewProduct();
        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }

    /** Цены в старых заказах не меняются: в позиции хранится своя unitPriceCents. */
    public function update(Product $product, ProductData $data): void
    {
        $data->applyTo($product);
        $this->em->flush();
    }

    /** Артикул уникален; $current — редактируемый товар, он сам себе не мешает. */
    public function isSkuTaken(?string $sku, ?Product $current = null): bool
    {
        if ($sku === null) {
            return false;
        }
        $existing = $this->products->findOneBy(['sku' => $sku]);

        return $existing !== null && $existing !== $current;
    }
}
