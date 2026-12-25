<?php

/*
 * Что это: Репозиторий товаров (Doctrine).
 * Что делает: Каталог по порядку, самые продаваемые товары, страницы для API.
 */

declare(strict_types=1);

namespace App\Repository;

use App\Entity\OrderItem;
use App\Entity\OrderStatus;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use App\Api\ListQuery;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Product> */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /** @return list<Product> */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('p')
            ->orderBy('p.active', 'DESC')
            ->addOrderBy('p.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Самые продаваемые товары по количеству в оплаченных и выполненных заказах.
     *
     * @return list<array{id: int, name: string, sku: string, soldQuantity: int, revenueCents: int}>
     */
    public function findTopSellingProducts(int $limit = 5, ?\DateTimeImmutable $since = null, ?\DateTimeImmutable $until = null): array
    {
        $qb = $this->createQueryBuilder('p')
            ->select('p.id, p.name, p.sku')
            ->addSelect('SUM(i.quantity) AS soldQuantity')
            ->addSelect('SUM(i.quantity * i.unitPriceCents * (100 - o.discountPercent)) AS revenueRaw')
            ->join(OrderItem::class, 'i', Join::WITH, 'i.product = p')
            ->join('i.order', 'o')
            ->where('o.status IN (:statuses)')
            ->setParameter('statuses', OrderStatus::revenueValues())
            ->groupBy('p.id, p.name, p.sku')
            ->orderBy('soldQuantity', 'DESC')
            ->addOrderBy('revenueRaw', 'DESC')
            ->setMaxResults($limit);
        if ($since !== null) {
            $qb->andWhere('o.createdAt >= :since')->setParameter('since', $since);
        }
        if ($until !== null) {
            $qb->andWhere('o.createdAt < :until')->setParameter('until', $until);
        }

        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'sku' => $r['sku'],
            'soldQuantity' => (int) $r['soldQuantity'],
            'revenueCents' => intdiv((int) $r['revenueRaw'] + 50, 100),
        ], $qb->getQuery()->getArrayResult());
    }

    /** Поля сортировки для GET /api/products. */
    public const array API_SORT_FIELDS = ['id', 'name', 'sku', 'priceCents'];

    /**
     * Страница каталога для API: поиск по названию и артикулу, ?status=active|inactive.
     *
     * @return array{0: list<Product>, 1: int}
     */
    public function apiPage(ListQuery $query): array
    {
        $qb = $this->createQueryBuilder('p')
            ->orderBy('p.' . $query->sortField, $query->sortDirection)
            ->addOrderBy('p.id', 'ASC')
            ->setFirstResult($query->offset())
            ->setMaxResults($query->limit);
        if ($query->search !== '') {
            $qb->andWhere('p.name LIKE :q OR p.sku LIKE :q')->setParameter('q', '%' . addcslashes($query->search, '%_\\') . '%');
        }
        if ($query->status !== null) {
            $qb->andWhere('p.active = :active')->setParameter('active', $query->status === 'active');
        }
        $paginator = new Paginator($qb->getQuery());

        return [iterator_to_array($paginator, false), count($paginator)];
    }
}
