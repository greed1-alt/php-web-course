<?php

/*
 * Что это: Интеграционный тест показателей (ЛР 12).
 * Что делает: Сверяет SQL-агрегаты выручки, себестоимости, статусов и новых клиентов с расчётом в PHP на
 *   тестовой базе.
 */

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\OrderStatus;
use App\Repository\CustomerRepository;
use App\Repository\SalesOrderRepository;
use App\Service\DashboardService;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Агрегатные запросы dashboard (ЛР 12) на тестовой БД сверяются с расчётом в PHP по тем же данным. */
#[Group('dashboard')]
#[Group('profitability')]
final class DashboardIntegrationTest extends KernelTestCase
{
    private SalesOrderRepository $orders;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->orders = static::getContainer()->get(SalesOrderRepository::class);
    }

    public function testRevenueAndCostMatchPhpCalculation(): void
    {
        $revenue = 0;
        $cost = 0;
        foreach ($this->orders->findAll() as $order) {
            if (in_array($order->getStatus()->value, OrderStatus::revenueValues(), true)) {
                $revenue += $order->getTotalCents();
                foreach ($order->getItems() as $item) {
                    $cost += $item->getLineCostCents();
                }
            }
        }

        $summary = $this->orders->revenueSummary();
        self::assertSame($revenue, $summary['revenueCents']);
        self::assertSame($cost, $summary['costCents']);
        self::assertGreaterThan(0, $cost); // себестоимость сохранена в позициях фикстур
    }

    public function testGrossProfitAndMarginInSummary(): void
    {
        $summary = static::getContainer()->get(DashboardService::class)->summary();

        self::assertSame($summary['revenueCents'] - $summary['costCents'], $summary['grossProfitCents']);
        self::assertSame(round($summary['grossProfitCents'] * 100 / $summary['revenueCents'], 2), $summary['grossMarginPercent']);
    }

    public function testOrdersByStatusCoverAllOrders(): void
    {
        $byStatus = $this->orders->countByStatus();

        self::assertSame(array_map(static fn (OrderStatus $s) => $s->value, OrderStatus::cases()), array_keys($byStatus));
        self::assertSame($this->orders->count([]), array_sum($byStatus));
        self::assertSame(count($this->orders->findByStatus(OrderStatus::Cancelled)), $byStatus['cancelled']);
    }

    public function testCustomRangeCountsOnlyOrdersInside(): void
    {
        [$since, $until] = DashboardService::range('custom', '2026-08-01', '2026-09-30');
        $expected = count(array_filter(
            $this->orders->findAll(),
            static fn ($o) => $o->getCreatedAt() >= $since && $o->getCreatedAt() < $until,
        ));

        self::assertSame($expected, $this->orders->countSince($since, $until));
        self::assertSame($expected, array_sum($this->orders->countByStatus($since, $until)));
    }

    public function testFuturePeriodIsEmptyAndMarginUndefined(): void
    {
        [$since, $until] = DashboardService::range('custom', '2030-01-01', '2030-01-31');
        $summary = static::getContainer()->get(DashboardService::class)->summary($since, $until);

        self::assertSame(0, $summary['orders']);
        self::assertSame(0, $summary['revenueCents']);
        self::assertNull($summary['grossMarginPercent']); // выручка 0 — маржа не определена
        self::assertSame([], $summary['topCustomers']);
        self::assertSame([], $summary['topProducts']);
    }

    public function testNewCustomersCount(): void
    {
        [$since, $until] = DashboardService::range('custom', '2026-01-01', '2026-12-31');
        $customers = static::getContainer()->get(CustomerRepository::class);
        $expected = count(array_filter(
            $customers->findAll(),
            static fn ($c) => $c->getCreatedAt() >= $since && $c->getCreatedAt() < $until,
        ));

        self::assertSame($expected, $customers->countCreatedBetween($since, $until));
        self::assertSame($customers->count([]), $customers->countCreatedBetween());
    }
}
