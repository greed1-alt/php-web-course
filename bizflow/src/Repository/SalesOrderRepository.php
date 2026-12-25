<?php

/*
 * Что это: Репозиторий заказов (Doctrine).
 * Что делает: Выборки заказов, постраничный вывод без N+1, выручка и себестоимость за период, заказы по
 *   статусам.
 */

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use App\Entity\OrderStatus;
use App\Entity\SalesOrder;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use App\Api\ListQuery;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SalesOrder> */
class SalesOrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SalesOrder::class);
    }

    /**
     * Заказы за период [from, to) (QueryBuilder).
     *
     * @return list<SalesOrder>
     */
    public function findByPeriod(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->withCustomerAndItems()
            ->where('o.createdAt >= :from AND o.createdAt < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('o.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Заказы клиента вместе с позициями — одним запросом, без N+1.
     *
     * @return list<SalesOrder>
     */
    public function findByCustomer(Customer $customer): array
    {
        return $this->createQueryBuilder('o')
            ->addSelect('i')
            ->leftJoin('o.items', 'i')
            ->where('o.customer = :customer')
            ->setParameter('customer', $customer)
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<SalesOrder> */
    public function findByStatus(OrderStatus $status): array
    {
        return $this->withCustomerAndItems()
            ->where('o.status = :status')
            ->setParameter('status', $status->value)
            ->orderBy('o.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** Один заказ с клиентом, позициями и товарами. */
    public function findWithItems(int $id): ?SalesOrder
    {
        return $this->withCustomerAndItems()
            ->addSelect('p')
            ->leftJoin('i.product', 'p')
            ->where('o.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Страница списка заказов. Paginator правильно считает страницы,
     * даже когда коллекция позиций подгружается через JOIN.
     *
     * @return Paginator<SalesOrder>
     */
    public function paginate(int $page, int $perPage, ?OrderStatus $status = null): Paginator
    {
        $qb = $this->withCustomerAndItems()
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        if ($status !== null) {
            $qb->where('o.status = :status')->setParameter('status', $status->value);
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: true);
    }

    /**
     * Выручка с учётом скидок и число оплаченных/выполненных заказов — один DQL-запрос.
     * Скидка применяется как (100 - discountPercent) / 100, деление — в PHP с округлением.
     *
     * Себестоимость — по unitCostCents, сохранённой в позиции на момент заказа (ЛР 12).
     * $until — граница «до» (не включая), для произвольного периода.
     *
     * @return array{ordersCount: int, revenueCents: int, costCents: int}
     */
    public function revenueSummary(?\DateTimeImmutable $since = null, ?\DateTimeImmutable $until = null): array
    {
        $dql = 'SELECT COUNT(DISTINCT o.id) AS ordersCount,
                       COALESCE(SUM(i.quantity * i.unitPriceCents * (100 - o.discountPercent)), 0) AS revenueRaw,
                       COALESCE(SUM(i.quantity * i.unitCostCents), 0) AS costCents
                FROM App\Entity\SalesOrder o
                JOIN o.items i
                WHERE o.status IN (:statuses)';
        if ($since !== null) {
            $dql .= ' AND o.createdAt >= :since';
        }
        if ($until !== null) {
            $dql .= ' AND o.createdAt < :until';
        }

        $query = $this->getEntityManager()->createQuery($dql)
            ->setParameter('statuses', OrderStatus::revenueValues());
        if ($since !== null) {
            $query->setParameter('since', $since);
        }
        if ($until !== null) {
            $query->setParameter('until', $until);
        }
        $row = $query->getSingleResult();

        return [
            'ordersCount' => (int) $row['ordersCount'],
            'revenueCents' => intdiv((int) $row['revenueRaw'] + 50, 100),
            'costCents' => (int) $row['costCents'],
        ];
    }

    /**
     * Число заказов по статусам за период — один запрос с GROUP BY (ЛР 12).
     *
     * @return array<string, int> значение статуса => количество; статусы без заказов — 0
     */
    public function countByStatus(?\DateTimeImmutable $since = null, ?\DateTimeImmutable $until = null): array
    {
        $qb = $this->createQueryBuilder('o')
            ->select('o.status AS status, COUNT(o.id) AS ordersCount')
            ->groupBy('o.status');
        if ($since !== null) {
            $qb->andWhere('o.createdAt >= :since')->setParameter('since', $since);
        }
        if ($until !== null) {
            $qb->andWhere('o.createdAt < :until')->setParameter('until', $until);
        }

        $counts = array_fill_keys(array_map(static fn (OrderStatus $s) => $s->value, OrderStatus::cases()), 0);
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $status = $row['status'] instanceof OrderStatus ? $row['status']->value : (string) $row['status'];
            $counts[$status] = (int) $row['ordersCount'];
        }

        return $counts;
    }

    /** Число заказов за период (null — за всё время). */
    public function countSince(?\DateTimeImmutable $since = null, ?\DateTimeImmutable $until = null): int
    {
        if ($since === null && $until === null) {
            return $this->count([]);
        }

        $qb = $this->createQueryBuilder('o')->select('COUNT(o.id)');
        if ($since !== null) {
            $qb->andWhere('o.createdAt >= :since')->setParameter('since', $since);
        }
        if ($until !== null) {
            $qb->andWhere('o.createdAt < :until')->setParameter('until', $until);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Последние заказы, оформленные пользователем (для страницы профиля).
     *
     * @return list<SalesOrder>
     */
    public function findByCreator(User $user, int $limit = 10): array
    {
        return $this->createQueryBuilder('o')
            ->addSelect('c')
            ->join('o.customer', 'c')
            ->where('o.createdBy = :user')
            ->setParameter('user', $user)
            ->orderBy('o.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    private function withCustomerAndItems(): QueryBuilder
    {
        return $this->createQueryBuilder('o')
            ->addSelect('c', 'i')
            ->join('o.customer', 'c')
            ->leftJoin('o.items', 'i');
    }

    /** Поля сортировки для GET /api/orders. */
    public const array API_SORT_FIELDS = ['id', 'createdAt', 'number'];

    /**
     * Страница заказов для API: поиск по номеру заказа и имени клиента, фильтр по статусу.
     * Клиент и позиции загружаются тем же запросом (без N+1), Paginator считает заказы, а не строки JOIN.
     *
     * @return array{0: list<SalesOrder>, 1: int}
     */
    public function apiPage(ListQuery $query): array
    {
        $qb = $this->withCustomerAndItems()
            ->leftJoin('i.product', 'p')
            ->addSelect('p')
            ->orderBy('o.' . $query->sortField, $query->sortDirection)
            ->addOrderBy('o.id', 'DESC')
            ->setFirstResult($query->offset())
            ->setMaxResults($query->limit);
        if ($query->search !== '') {
            $qb->andWhere('o.number LIKE :q OR c.name LIKE :q')->setParameter('q', '%' . addcslashes($query->search, '%_\\') . '%');
        }
        if ($query->status !== null) {
            $qb->andWhere('o.status = :status')->setParameter('status', $query->status);
        }
        $paginator = new Paginator($qb->getQuery(), fetchJoinCollection: true);

        return [iterator_to_array($paginator, false), count($paginator)];
    }
}
