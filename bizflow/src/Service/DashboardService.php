<?php

/*
 * Что это: Сервис показателей панели управления.
 * Что делает: Собирает показатели /dashboard за 7/30/90 дней или свой период: выручка, прибыль, маржа, заказы
 *   по статусам, новые клиенты, топ-5.
 */

declare(strict_types=1);

namespace App\Service;

use App\Entity\OrderStatus;
use App\Repository\CustomerRepository;
use App\Repository\ProductRepository;
use App\Repository\SalesOrderRepository;

/**
 * Показатели /dashboard за выбранный период. Все цифры считаются в БД агрегатными запросами,
 * сущности заказов в память не загружаются. Прибыль и маржу считает ProfitabilityService.
 */
final readonly class DashboardService
{
    /** Допустимые периоды: ключ хранится в сессии. custom — свои даты «с» и «по» (ЛР 12). */
    public const array PERIODS = [
        '7' => '7 дней',
        '30' => '30 дней',
        '90' => '90 дней',
        '365' => 'год',
        'all' => 'всё время',
        'custom' => 'свой период',
    ];

    /** Самый длинный произвольный период — защита от тяжёлых запросов. */
    public const int MAX_CUSTOM_DAYS = 3 * 366;

    public function __construct(
        private CustomerRepository $customers,
        private SalesOrderRepository $orders,
        private ProductRepository $products,
        private ProfitabilityService $profitability,
    ) {
    }

    /** Начало периода; null — за всё время. Для custom используйте range(). */
    public static function since(string $period, ?\DateTimeImmutable $today = null): ?\DateTimeImmutable
    {
        if (!array_key_exists($period, self::PERIODS) || $period === 'custom') {
            throw new \InvalidArgumentException('Неизвестный период.');
        }

        return $period === 'all' ? null : ($today ?? new \DateTimeImmutable('today'))->modify(sprintf('-%d days', (int) $period));
    }

    /**
     * Границы периода [с, до): «до» не включается. Для custom даты — в формате ГГГГ-ММ-ДД, обе включительно.
     *
     * @return array{0: ?\DateTimeImmutable, 1: ?\DateTimeImmutable}
     *
     * @throws \InvalidArgumentException неверный период или даты
     */
    public static function range(string $period, ?string $from = null, ?string $to = null, ?\DateTimeImmutable $today = null): array
    {
        if ($period !== 'custom') {
            return [self::since($period, $today), null];
        }

        $start = self::date($from, 'from');
        $end = self::date($to, 'to');
        if ($start > $end) {
            throw new \InvalidArgumentException('Дата «с» позже даты «по».');
        }
        if ($start->diff($end)->days > self::MAX_CUSTOM_DAYS) {
            throw new \InvalidArgumentException('Период не длиннее трёх лет.');
        }

        return [$start, $end->modify('+1 day')];
    }

    /**
     * @return array{
     *     customers: int, newCustomers: int, orders: int, ordersByStatus: list<array{status: OrderStatus, count: int}>,
     *     revenueCents: int, costCents: int, grossProfitCents: int, grossMarginPercent: ?float, averageOrderCents: int,
     *     topCustomers: list<array<string, mixed>>, topProducts: list<array<string, mixed>>
     * }
     */
    public function summary(?\DateTimeImmutable $since = null, ?\DateTimeImmutable $until = null): array
    {
        $revenue = $this->orders->revenueSummary($since, $until);
        $grossProfit = $this->profitability->grossProfit($revenue['revenueCents'], $revenue['costCents']);

        $byStatus = [];
        foreach ($this->orders->countByStatus($since, $until) as $value => $count) {
            $byStatus[] = ['status' => OrderStatus::from($value), 'count' => $count];
        }

        return [
            'customers' => $this->customers->count([]),
            'newCustomers' => $this->customers->countCreatedBetween($since, $until),
            'orders' => $this->orders->countSince($since, $until),
            'ordersByStatus' => $byStatus,
            'revenueCents' => $revenue['revenueCents'],
            'costCents' => $revenue['costCents'],
            'grossProfitCents' => $grossProfit,
            'grossMarginPercent' => $this->profitability->grossMarginPercent($revenue['revenueCents'], $grossProfit),
            'averageOrderCents' => self::average($revenue['revenueCents'], $revenue['ordersCount']),
            'topCustomers' => $this->customers->findTopByRevenue(5, $since, $until),
            'topProducts' => $this->products->findTopSellingProducts(5, $since, $until),
        ];
    }

    /** Средний чек с округлением до копейки (целочисленно, без float). */
    public static function average(int $revenueCents, int $ordersCount): int
    {
        return $ordersCount > 0 ? intdiv($revenueCents * 2 + $ordersCount, $ordersCount * 2) : 0;
    }

    private static function date(?string $value, string $field): \DateTimeImmutable
    {
        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException(sprintf('Дата «%s» — в формате ГГГГ-ММ-ДД.', $field === 'from' ? 'с' : 'по'));
        }

        return $date;
    }
}
