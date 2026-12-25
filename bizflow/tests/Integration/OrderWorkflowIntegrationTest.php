<?php

/*
 * Что это: Интеграционный тест оформления заказа (ЛР 12).
 * Что делает: Добавление позиции и пересчёт скидки, история статусов, себестоимость в позиции и фильтры
 *   клиентов на настоящей БД.
 */

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\OrderStatus;
use App\Form\Model\NewOrderData;
use App\Form\Model\NewOrderLine;
use App\Repository\CustomerRepository;
use App\Repository\ProductRepository;
use App\Repository\SalesOrderRepository;
use App\Repository\UserRepository;
use App\Service\OrderService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Заказ на настоящей БД (ЛР 12): позиции, пересчёт скидки, история статусов, себестоимость. */
#[Group('pricing')]
#[Group('order-transitions')]
final class OrderWorkflowIntegrationTest extends KernelTestCase
{
    public function testAddItemIsSavedAndDiscountRecalculated(): void
    {
        self::bootKernel();
        $order = $this->createOrder('olga@example.com', 'PB-001', 1); // 10 мест, клиент не VIP и не постоянный
        self::assertSame(0, $order->getDiscountPercent());

        $this->service()->addItem($order, $this->product('PB-001'), 1);
        $id = $order->getId();
        $this->em()->clear();

        $reloaded = static::getContainer()->get(SalesOrderRepository::class)->find($id);
        self::assertCount(1, $reloaded->getItems());
        self::assertSame(2, $reloaded->getItems()->first()->getQuantity());
        self::assertSame(5, $reloaded->getDiscountPercent()); // объём от 20 мест
    }

    public function testStatusHistoryIsSaved(): void
    {
        self::bootKernel();
        $order = $this->createOrder('olga@example.com', 'PT-002', 1);
        $manager = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'manager@parsimony.test']);

        $this->service()->changeStatus($order, OrderStatus::Confirmed, $manager);
        $this->service()->changeStatus($order, OrderStatus::Paid, $manager);
        $id = $order->getId();
        $this->em()->clear();

        $changes = static::getContainer()->get(SalesOrderRepository::class)->find($id)->getStatusChanges();
        self::assertCount(2, $changes);
        self::assertSame(OrderStatus::Paid, $changes->last()->getToStatus());
        self::assertSame('manager@parsimony.test', $changes->last()->getChangedBy()?->getUserIdentifier());
    }

    public function testItemKeepsCostAfterProductCostChange(): void
    {
        self::bootKernel();
        $order = $this->createOrder('olga@example.com', 'GA-005', 1);
        $product = $this->product('GA-005');
        $costAtOrder = $product->getCostCents();
        $product->update($product->getName(), $product->getSku(), $costAtOrder + 100_000, $product->getPriceCents(), true);
        $this->em()->flush();
        $id = $order->getId();
        $this->em()->clear();

        $item = static::getContainer()->get(SalesOrderRepository::class)->find($id)->getItems()->first();
        self::assertSame($costAtOrder, $item->getUnitCostCents());
    }

    public function testCustomerFilters(): void
    {
        self::bootKernel();
        $customers = static::getContainer()->get(CustomerRepository::class);

        self::assertCount(2, $customers->search(filter: 'without_orders'));  // в фикстурах двое без заказов
        self::assertCount(18, $customers->search(filter: 'with_orders'));
        self::assertCount(20, $customers->search());
    }

    private function createOrder(string $customerEmail, string $sku, int $quantity): \App\Entity\SalesOrder
    {
        $container = static::getContainer();
        $data = new NewOrderData();
        $data->customer = $container->get(CustomerRepository::class)->findOneBy(['email' => $customerEmail]);
        $line = new NewOrderLine();
        $line->product = $this->product($sku);
        $line->quantity = $quantity;
        $data->lines = [$line];

        return $this->service()->create($data, $container->get(UserRepository::class)->findOneBy(['email' => 'sales@parsimony.test']));
    }

    private function product(string $sku): \App\Entity\Product
    {
        return static::getContainer()->get(ProductRepository::class)->findOneBy(['sku' => $sku]);
    }

    private function service(): OrderService
    {
        return static::getContainer()->get(OrderService::class);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
