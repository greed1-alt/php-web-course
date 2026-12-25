<?php

/*
 * Что это: Репозиторий изображений (ЛР 9).
 * Что делает: Находит изображения товара, новые сверху.
 */

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Media;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Media> */
class MediaRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Media::class);
    }

    /** @return list<Media> */
    public function findForProduct(Product $product): array
    {
        return $this->findBy(['product' => $product], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }
}
