<?php

/*
 * Что это: Контроллер клиентов (ЛР 2).
 * Что делает: Отдаёт список клиентов, карточку и заказы клиента, создаёт клиента; работает через интерфейс
 *   репозитория, не зная, PDO это или MySQLi.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Customer;
use App\Domain\DuplicateEmailException;
use App\Http\Request;
use App\Http\Response;
use App\Repository\CustomerRepositoryInterface;
use App\Repository\ReportRepositoryInterface;

/** Контроллер работает только с интерфейсами — ему всё равно, PDO это или MySQLi. */
final class CustomerController
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly ReportRepositoryInterface $reports,
    ) {
    }

    /** GET /customers */
    public function list(Request $request): Response
    {
        return Response::json(['customers' => array_map(fn (Customer $c) => $c->toArray(), $this->customers->findAll())]);
    }

    /**
     * GET /customers/{id}
     *
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): Response
    {
        $customer = $this->customers->find((int) $params['id']);
        if ($customer === null) {
            return Response::json(['error' => 'Клиент не найден.'], 404);
        }

        return Response::json($customer->toArray() + [
            'orders_count' => $this->reports->customerOrderCount($customer->id),
            'orders_total_cents' => $this->reports->customerOrderTotal($customer->id),
        ]);
    }

    /**
     * GET /customers/{id}/orders
     *
     * @param array<string, string> $params
     */
    public function orders(Request $request, array $params): Response
    {
        $id = (int) $params['id'];
        if ($this->customers->find($id) === null) {
            return Response::json(['error' => 'Клиент не найден.'], 404);
        }

        return Response::json(['customer_id' => $id, 'orders' => $this->reports->customerOrders($id)]);
    }

    /** POST /customers (поля name, email) */
    public function create(Request $request): Response
    {
        $name = is_string($request->input('name')) ? trim($request->input('name')) : '';
        $email = is_string($request->input('email')) ? trim($request->input('email')) : '';

        if ($name === '' || mb_strlen($name) > 255) {
            return Response::json(['error' => 'Поле name обязательно (до 255 символов).'], 400);
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return Response::json(['error' => 'Поле email должно быть корректным адресом.'], 400);
        }

        try {
            $customer = $this->customers->create($name, $email);
        } catch (DuplicateEmailException $e) {
            return Response::json(['error' => $e->getMessage()], 409);
        }

        return Response::json($customer->toArray(), 201);
    }
}
