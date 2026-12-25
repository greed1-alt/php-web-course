<?php

/*
 * Что это: Контроллер заказов (ЛР 2).
 * Что делает: Принимает данные заказа с позициями и создаёт его через репозиторий в одной транзакции.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Domain\InvalidOrderException;
use App\Domain\OrderStatus;
use App\Http\Request;
use App\Http\Response;
use App\Repository\CustomerRepositoryInterface;
use App\Repository\OrderRepositoryInterface;

final class OrderController
{
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly CustomerRepositoryInterface $customers,
    ) {
    }

    /** POST /orders: customer_id, status (необязательно), items[] = {title, quantity, price_cents} */
    public function create(Request $request): Response
    {
        $customerId = filter_var($request->input('customer_id'), FILTER_VALIDATE_INT);
        if ($customerId === false || $this->customers->find($customerId) === null) {
            return Response::json(['error' => 'Клиент не найден.'], 404);
        }

        $status = OrderStatus::tryFrom((string) ($request->input('status') ?? 'new'));
        if ($status === null) {
            return Response::json(['error' => 'Недопустимый статус заказа.'], 400);
        }

        $items = $request->input('items');
        if (!is_array($items)) {
            return Response::json(['error' => 'Поле items должно быть списком позиций.'], 400);
        }

        try {
            $orderId = $this->orders->createWithItems($customerId, array_values($items), $status);
        } catch (InvalidOrderException $e) {
            // транзакция уже откатена в репозитории
            return Response::json(['error' => $e->getMessage()], 400);
        }

        return Response::json(['id' => $orderId, 'customer_id' => $customerId], 201);
    }
}
