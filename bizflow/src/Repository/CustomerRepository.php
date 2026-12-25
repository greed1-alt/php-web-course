<?php

/*
 * Что это: Репозиторий клиентов (Doctrine).
 * Что делает: Поиск, сортировка и фильтры, топ по выручке, новые клиенты за период, страницы для API.
 */

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use App\Entity\OrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use App\Api\ListQuery;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Customer> */
class CustomerRepository extends ServiceEntityRepository
{
    /** Whitelist полей сортировки: в orderBy попадает только значение из этого списка. */
    public const array SORT_FIELDS = ['id', 'name', 'email'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Customer::class);
    }

    public function save(Customer $customer): void
    {
        $this->getEntityManager()->persist($customer);
        $this->getEntityManager()->flush();
    }

    /**
     * Список клиентов с поиском и сортировкой (QueryBuilder).
     *
     * @return list<Customer>
     */
    /** Фильтры списка клиентов (ЛР 12). */
    public const array FILTERS = [
        'all' => 'Все',
        'with_orders' => 'С заказами',
        'without_orders' => 'Без заказов',
        'new' => 'Новые за 30 дней',
    ];

    public function search(string $search = '', string $sort = 'id', int $limit = 50, string $filter = 'all'): array
    {
        if (!array_key_exists($filter, self::FILTERS)) {
            throw new \InvalidArgumentException('Недопустимый фильтр.');
        }
        if (!in_array($sort, self::SORT_FIELDS, true)) {
            throw new \InvalidArgumentException('Недопустимое поле сортировки.');
        }

        $qb = $this->createQueryBuilder('c')
            ->orderBy('c.' . $sort, 'ASC')
            ->setMaxResults($limit);

        if ($search !== '') {
            // % и _ внутри LIKE экранируются, значение передаётся параметром
            $qb->andWhere('c.name LIKE :q OR c.email LIKE :q OR c.company LIKE :q')
                ->setParameter('q', '%' . addcslashes($search, '%_\\') . '%');
        }
        // Подзапрос EXISTS, а не JOIN: клиент не дублируется по числу заказов
        match ($filter) {
            'with_orders' => $qb->andWhere('EXISTS (SELECT o1.id FROM App\Entity\SalesOrder o1 WHERE o1.customer = c)'),
            'without_orders' => $qb->andWhere('NOT EXISTS (SELECT o2.id FROM App\Entity\SalesOrder o2 WHERE o2.customer = c)'),
            'new' => $qb->andWhere('c.createdAt >= :newSince')->setParameter('newSince', new \DateTimeImmutable('-30 days')),
            default => null,
        };

        return $qb->getQuery()->getResult();
    }

    /**
     * Активные клиенты — те, у кого есть заказы начиная с указанной даты (QueryBuilder).
     *
     * @return list<Customer>
     */
    public function findActiveCustomers(\DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('c')
            ->distinct()
            ->join('c.orders', 'o')
            ->where('o.createdAt >= :since')
            ->setParameter('since', $since)
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Крупнейшие клиенты по выручке с учётом скидок (QueryBuilder + агрегаты).
     * Возвращает скалярные строки, а не сущности: без лишней hydration и без N+1.
     *
     * @return list<array{id: int, name: string, email: string, ordersCount: int, revenueCents: int}>
     */
    public function findTopByRevenue(int $limit = 5, ?\DateTimeImmutable $since = null, ?\DateTimeImmutable $until = null): array
    {
        $qb = $this->createQueryBuilder('c')
            ->select('c.id, c.name, c.email')
            ->addSelect('COUNT(DISTINCT o.id) AS ordersCount')
            ->addSelect('SUM(i.quantity * i.unitPriceCents * (100 - o.discountPercent)) AS revenueRaw')
            ->join('c.orders', 'o')
            ->join('o.items', 'i')
            ->where('o.status IN (:statuses)')
            ->setParameter('statuses', OrderStatus::revenueValues())
            ->groupBy('c.id, c.name, c.email')
            ->orderBy('revenueRaw', 'DESC')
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
            'email' => $r['email'],
            'ordersCount' => (int) $r['ordersCount'],
            'revenueCents' => intdiv((int) $r['revenueRaw'] + 50, 100),
        ], $qb->getQuery()->getArrayResult());
    }

    /** Новые клиенты за период — по дате создания карточки (ЛР 12). */
    public function countCreatedBetween(?\DateTimeImmutable $since = null, ?\DateTimeImmutable $until = null): int
    {
        $qb = $this->createQueryBuilder('c')->select('COUNT(c.id)');
        if ($since !== null) {
            $qb->andWhere('c.createdAt >= :since')->setParameter('since', $since);
        }
        if ($until !== null) {
            $qb->andWhere('c.createdAt < :until')->setParameter('until', $until);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /** Поля сортировки для GET /api/customers. */
    public const array API_SORT_FIELDS = ['id', 'name', 'email', 'createdAt'];

    /**
     * Страница клиентов для API: поиск по имени, email и компании.
     *
     * @return array{0: list<Customer>, 1: int} клиенты и общее число найденных
     */
    public function apiPage(ListQuery $query): array
    {
        $qb = $this->createQueryBuilder('c')
            ->orderBy('c.' . $query->sortField, $query->sortDirection)
            ->addOrderBy('c.id', 'ASC')
            ->setFirstResult($query->offset())
            ->setMaxResults($query->limit);
        if ($query->search !== '') {
            $qb->andWhere('c.name LIKE :q OR c.email LIKE :q OR c.company LIKE :q')
                ->setParameter('q', '%' . addcslashes($query->search, '%_\\') . '%');
        }
        $paginator = new Paginator($qb->getQuery());

        return [iterator_to_array($paginator, false), count($paginator)];
    }
}
