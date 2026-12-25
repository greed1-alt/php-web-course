<?php

/*
 * Что это: Интеграционный тест репозиториев (ЛР 5).
 * Что делает: Объём фикстур, топ клиентов и товаров, выборки по статусу и периоду, отсутствие N+1, показатели
 *   панели.
 */

declare(strict_types=1);

namespace App\Tests\Integration;

use App\DataFixtures\AppFixtures;
use App\Entity\OrderItem;
use App\Entity\OrderStatus;
use App\Entity\SalesOrder;
use App\Repository\CustomerRepository;
use App\Repository\ProductRepository;
use App\Repository\SalesOrderRepository;
use App\Service\DashboardService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Интеграционные тесты репозиториев на тестовой БД с загруженными фикстурами
 * (doctrine:fixtures:load --env=test). Каждый тест откатывается DAMA DoctrineTestBundle.
 */
#[Group('dashboard')]
final class RepositoryTest extends KernelTestCase
{
    private CustomerRepository $customers;
    private SalesOrderRepository $orders;
    private ProductRepository $products;

    protected function setUp(): void
    {
        self::bootKernel();
        $c = static::getContainer();
        $this->customers = $c->get(CustomerRepository::class);
        $this->orders = $c->get(SalesOrderRepository::class);
        $this->products = $c->get(ProductRepository::class);
    }

    public function testFixturesVolume(): void
    {
        $items = static::getContainer()->get(EntityManagerInterface::class)->getRepository(OrderItem::class);

        self::assertGreaterThanOrEqual(20, $this->customers->count([]));
        self::assertGreaterThanOrEqual(30, $this->products->count([]));
        self::assertGreaterThanOrEqual(50, $this->orders->count([]));
        self::assertGreaterThanOrEqual(100, $items->count([]));
    }

    public function testTopCustomersSortedAndMatchOrders(): void
    {
        $top = $this->customers->findTopByRevenue(5);

        self::assertCount(5, $top);
        $revenues = array_column($top, 'revenueCents');
        $sorted = $revenues;
        rsort($sorted);
        self::assertSame($sorted, $revenues);

        // Сверка агрегата с суммой заказов, посчитанной в PHP
        $leader = $this->customers->find($top[0]['id']);
        $expected = 0;
        foreach ($this->orders->findByCustomer($leader) as $order) {
            if (in_array($order->getStatus()->value, OrderStatus::revenueValues(), true)) {
                $expected += $order->getTotalCents();
            }
        }
        self::assertSame($expected, $top[0]['revenueCents']);
    }

    public function testFindByStatus(): void
    {
        $orders = $this->orders->findByStatus(OrderStatus::Cancelled);

        foreach ($orders as $order) {
            self::assertSame(OrderStatus::Cancelled, $order->getStatus());
        }
    }

    public function testFindByPeriod(): void
    {
        $to = new \DateTimeImmutable(AppFixtures::BASE_DATE);
        $from = $to->modify('-30 days');
        $orders = $this->orders->findByPeriod($from, $to->modify('+1 day'));

        self::assertNotEmpty($orders);
        foreach ($orders as $order) {
            self::assertGreaterThanOrEqual($from, $order->getCreatedAt());
        }
    }

    public function testFindByCustomerLoadsItemsWithoutExtraQueries(): void
    {
        $customer = $this->customers->findOneBy(['email' => 'ivan@example.com']);
        $orders = $this->orders->findByCustomer($customer);

        self::assertNotEmpty($orders);
        foreach ($orders as $order) {
            self::assertSame($customer->getId(), $order->getCustomer()->getId());
            self::assertTrue($order->getItems()->isInitialized()); // позиции загружены JOIN-ом, N+1 нет
        }
    }

    public function testActiveCustomersHaveRecentOrders(): void
    {
        $since = (new \DateTimeImmutable(AppFixtures::BASE_DATE))->modify('-60 days');
        $active = $this->customers->findActiveCustomers($since);

        self::assertNotEmpty($active);
        $emails = [];
        foreach ($active as $customer) {
            $emails[] = $customer->getEmail();
            $recent = array_filter(
                $this->orders->findByCustomer($customer),
                static fn (SalesOrder $o) => $o->getCreatedAt() >= $since,
            );
            self::assertNotEmpty($recent);
        }
        self::assertNotContains('svetlana@example.com', $emails); // у неё нет заказов
    }

    public function testTopSellingProductsSorted(): void
    {
        $top = $this->products->findTopSellingProducts(5);

        self::assertCount(5, $top);
        $qty = array_column($top, 'soldQuantity');
        $sorted = $qty;
        rsort($sorted);
        self::assertSame($sorted, $qty);
    }

    public function testDashboardSummary(): void
    {
        $summary = static::getContainer()->get(DashboardService::class)->summary();
        $revenue = $this->orders->revenueSummary();

        self::assertSame($this->customers->count([]), $summary['customers']);
        self::assertGreaterThan(0, $summary['revenueCents']);
        self::assertSame(DashboardService::average($revenue['revenueCents'], $revenue['ordersCount']), $summary['averageOrderCents']);
        self::assertCount(5, $summary['topCustomers']);
        self::assertCount(5, $summary['topProducts']);
    }
}
