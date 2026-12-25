<?php

/*
 * Что это: Unit-тест OrderService (ЛР 7).
 * Что делает: Все разрешённые и запрещённые переходы статусов с mock EntityManager и ручная скидка с пределом.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\OrderStatus;
use App\Entity\User;
use App\Exception\InvalidStatusTransitionException;
use App\Service\OrderNumberGenerator;
use App\Service\OrderService;
use App\Service\Discount\VolumeDiscountPolicy;
use App\Service\PricingService;
use App\Tests\Support\OrderFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Переходы статусов через OrderService. EntityManager — mock: проверяем,
 * что при разрешённом переходе вызывается flush(), а при запрещённом — нет.
 */
#[Group('order-transitions')]
#[Group('pricing')]
final class OrderServiceTest extends TestCase
{
    /** Все разрешённые переходы из задания. */
    private const array ALLOWED = [
        ['new', 'confirmed'],
        ['confirmed', 'paid'],
        ['paid', 'shipped'],
        ['shipped', 'completed'],
        ['new', 'cancelled'],
        ['confirmed', 'cancelled'],
    ];

    /** @return iterable<string, array{OrderStatus, OrderStatus}> */
    public static function allowedTransitions(): iterable
    {
        foreach (self::ALLOWED as [$from, $to]) {
            yield "$from → $to" => [OrderStatus::from($from), OrderStatus::from($to)];
        }
    }

    /** Все остальные пары статусов (30 штук), в том числе completed → new и cancelled → paid. */
    public static function forbiddenTransitions(): iterable
    {
        foreach (OrderStatus::cases() as $from) {
            foreach (OrderStatus::cases() as $to) {
                if (!in_array([$from->value, $to->value], self::ALLOWED, true)) {
                    yield "{$from->value} → {$to->value}" => [$from, $to];
                }
            }
        }
    }

    #[DataProvider('allowedTransitions')]
    public function testAllowedTransition(OrderStatus $from, OrderStatus $to): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');
        $order = OrderFactory::order(status: $from);

        $this->service($em)->changeStatus($order, $to);

        self::assertSame($to, $order->getStatus());
    }

    #[DataProvider('forbiddenTransitions')]
    public function testForbiddenTransition(OrderStatus $from, OrderStatus $to): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');
        $order = OrderFactory::order(status: $from);

        try {
            $this->service($em)->changeStatus($order, $to);
            self::fail('Ожидалось исключение InvalidStatusTransitionException.');
        } catch (InvalidStatusTransitionException $e) {
            self::assertSame($from, $order->getStatus()); // статус не изменился
            self::assertSame($from, $e->from);
            self::assertSame($to, $e->to);
        }
    }

    public function testCompletedToNewIsForbidden(): void
    {
        $this->expectException(InvalidStatusTransitionException::class);
        $this->service($this->createStub(EntityManagerInterface::class))
            ->changeStatus(OrderFactory::order(status: OrderStatus::Completed), OrderStatus::New);
    }

    public function testCancelledToPaidIsForbidden(): void
    {
        $this->expectException(InvalidStatusTransitionException::class);
        $this->service($this->createStub(EntityManagerInterface::class))
            ->changeStatus(OrderFactory::order(status: OrderStatus::Cancelled), OrderStatus::Paid);
    }

    public function testManualDiscountIsCappedByPricing(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');
        $order = OrderFactory::order();

        $quote = $this->service($em)->changeManualDiscount($order, 30);

        self::assertSame(30, $order->getManualDiscountPercent());
        self::assertSame(30, $order->getDiscountPercent());
        self::assertSame(30, $quote->discountPercent);
    }

    public function testManualDiscountAboveLimitRejected(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');

        $this->expectException(\InvalidArgumentException::class);
        $this->service($em)->changeManualDiscount(OrderFactory::order(), 31);
    }

    public function testStatusChangeIsRecordedInHistory(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');
        $order = OrderFactory::order();
        $manager = (new User())->setEmail('manager@parsimony.test')->setFullName('Менеджер');

        $this->service($em)->changeStatus($order, OrderStatus::Confirmed, $manager);

        self::assertCount(1, $order->getStatusChanges());
        $change = $order->getStatusChanges()->first();
        self::assertSame(OrderStatus::New, $change->getFromStatus());
        self::assertSame(OrderStatus::Confirmed, $change->getToStatus());
        self::assertSame($manager, $change->getChangedBy());
    }

    public function testForbiddenTransitionIsNotRecorded(): void
    {
        $order = OrderFactory::order(status: OrderStatus::Completed);
        try {
            $this->service($this->createStub(EntityManagerInterface::class))->changeStatus($order, OrderStatus::New);
        } catch (InvalidStatusTransitionException) {
        }

        self::assertCount(0, $order->getStatusChanges());
    }

    public function testAddItemMergesSameProductAndRecalculates(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->exactly(2))->method('flush');
        $order = OrderFactory::order(0);
        $business = OrderFactory::business();
        $service = new OrderService($em, new PricingService([new VolumeDiscountPolicy()], 30), new OrderNumberGenerator());

        $service->addItem($order, $business, 1);            // 10 мест — скидки нет
        self::assertSame(0, $order->getDiscountPercent());
        $quote = $service->addItem($order, $business, 1);   // ещё 10 — та же позиция, 20 мест

        self::assertCount(1, $order->getItems());
        self::assertSame(2, $order->getItems()->first()->getQuantity());
        self::assertSame(5, $quote->discountPercent);       // объём от 20 мест
        self::assertSame(5, $order->getDiscountPercent());
    }

    public function testAddItemOnlyToNewOrder(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');

        $this->expectException(\DomainException::class);
        $this->service($em)->addItem(OrderFactory::order(status: OrderStatus::Paid), OrderFactory::business(), 1);
    }

    public function testInactiveProductCannotBeAdded(): void
    {
        $product = OrderFactory::business();
        $product->deactivate();

        $this->expectException(\DomainException::class);
        $this->service($this->createStub(EntityManagerInterface::class))->addItem(OrderFactory::order(0), $product, 1);
    }

    public function testRecalculateAppliesCurrentRules(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');
        $order = OrderFactory::order(2); // 20 мест, скидка ещё не посчитана

        $quote = (new OrderService($em, new PricingService([new VolumeDiscountPolicy()], 30), new OrderNumberGenerator()))->recalculate($order);

        self::assertSame(5, $quote->discountPercent);
        self::assertSame(5, $order->getDiscountPercent());
    }

    private function service(EntityManagerInterface $em): OrderService
    {
        // PricingService и генератор — настоящие (final-классы без внешних зависимостей), правил скидок нет
        return new OrderService($em, new PricingService([], 30), new OrderNumberGenerator());
    }
}
