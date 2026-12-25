<?php

/*
 * Что это: Сервис операций с заказами.
 * Что делает: Оформление, добавление позиций, пересчёт скидки, смена статуса по правилам с записью в историю,
 *   ручная скидка и удаление.
 */

declare(strict_types=1);

namespace App\Service;

use App\Entity\OrderStatus;
use App\Entity\Product;
use App\Entity\SalesOrder;
use App\Entity\User;
use App\Exception\InvalidStatusTransitionException;
use App\Form\Model\NewOrderData;
use App\Service\Discount\PriceQuote;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Изменяющие операции с заказами (application service).
 * Права проверяет контроллер через SalesOrderVoter, здесь — только бизнес-правила и сохранение.
 */
final readonly class OrderService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PricingService $pricing,
        private OrderNumberGenerator $numbers,
    ) {
    }

    /** Заказ и позиции сохраняются в одной транзакции; скидку считает PricingService, номер — OrderNumberGenerator. */
    public function create(NewOrderData $data, User $author): SalesOrder
    {
        return $this->em->wrapInTransaction(function () use ($data, $author): SalesOrder {
            $order = new SalesOrder($data->customer, OrderStatus::New, null, $author);
            foreach ($data->filledLines() as $line) {
                $order->addItem($line->product, $line->quantity);
            }
            $order->assignNumber($this->numbers->generate($order->getCreatedAt()));
            $this->pricing->apply($order);
            $this->em->persist($order);

            return $order;
        });
    }

    /**
     * Единственный путь смены статуса: new → confirmed → paid → shipped → completed,
     * отмена — из new и confirmed.
     *
     * @throws InvalidStatusTransitionException если переход запрещён (заказ не меняется, flush не вызывается)
     */
    public function changeStatus(SalesOrder $order, OrderStatus $next, ?User $by = null): void
    {
        $current = $order->getStatus();
        if (!$current->canTransitionTo($next)) {
            throw new InvalidStatusTransitionException($current, $next);
        }
        $order->changeStatus($next);
        $order->recordStatusChange($current, $next, $by); // история заказа (ЛР 12)
        $this->em->flush();
    }

    /**
     * Добавить позицию в новый заказ (ЛР 12). Тот же товар ещё раз — увеличивается количество.
     * После изменения состава скидка пересчитывается: мог сработать объём от 20 мест.
     */
    public function addItem(SalesOrder $order, Product $product, int $quantity): PriceQuote
    {
        if ($order->getStatus() !== OrderStatus::New) {
            throw new \DomainException('Позиции можно добавлять только в новый заказ.');
        }
        if (!$product->isActive()) {
            throw new \DomainException('Товар снят с продажи.');
        }
        if ($quantity < 1) {
            throw new \InvalidArgumentException('Количество должно быть больше 0.');
        }

        $existing = $order->findItemFor($product);
        if ($existing !== null) {
            $existing->increaseQuantity($quantity);
        } else {
            $order->addItem($product, $quantity);
        }
        $quote = $this->pricing->apply($order);
        $this->em->flush();

        return $quote;
    }

    /** Пересчитать скидку по текущим правилам (например, клиент стал постоянным или VIP). */
    public function recalculate(SalesOrder $order): PriceQuote
    {
        if ($order->getStatus()->isFinal()) {
            throw new \DomainException('Выполненный или отменённый заказ не пересчитывается.');
        }
        $quote = $this->pricing->apply($order);
        $this->em->flush();

        return $quote;
    }

    /** Ручная скидка менеджера; итоговая скидка пересчитывается с учётом правил и предела. */
    public function changeManualDiscount(SalesOrder $order, int $percent): PriceQuote
    {
        if ($percent < 0 || $percent > $this->pricing->maxDiscountPercent()) {
            throw new \InvalidArgumentException(sprintf('Ручная скидка должна быть от 0 до %d %%.', $this->pricing->maxDiscountPercent()));
        }
        $order->changeManualDiscount($percent);
        $quote = $this->pricing->apply($order);
        $this->em->flush();

        return $quote;
    }

    public function delete(SalesOrder $order): void
    {
        $this->em->remove($order); // позиции удаляются каскадом (orphanRemoval + ON DELETE CASCADE)
        $this->em->flush();
    }
}
