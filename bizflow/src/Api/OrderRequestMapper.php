<?php

/*
 * Что это: Преобразование запроса заказа (ЛР 8).
 * Что делает: Находит клиента и товары по id из JSON и собирает данные для OrderService; ошибки — 422 по
 *   полям.
 */

declare(strict_types=1);

namespace App\Api;

use App\Api\Dto\CreateOrderRequest;
use App\Form\Model\NewOrderData;
use App\Form\Model\NewOrderLine;
use App\Repository\CustomerRepository;
use App\Repository\ProductRepository;

/**
 * id из JSON → сущности для OrderService::create(). Тот же NewOrderData, что и у HTML-формы,
 * поэтому правила оформления заказа (скидки, номер, транзакция) общие.
 */
final readonly class OrderRequestMapper
{
    public function __construct(
        private CustomerRepository $customers,
        private ProductRepository $products,
    ) {
    }

    /** @throws ApiProblemException 422, если клиента или товара нет, товар снят с продажи или повторяется */
    public function toNewOrderData(CreateOrderRequest $request): NewOrderData
    {
        $errors = [];
        $data = new NewOrderData();
        $data->customer = $this->customers->find((int) $request->customerId);
        if ($data->customer === null) {
            $errors[] = ['field' => 'customerId', 'message' => 'Клиент не найден.'];
        }

        $seen = [];
        foreach ($request->lines ?? [] as $i => $line) {
            $id = (int) $line['productId'];
            $product = $this->products->find($id);
            if ($product === null) {
                $errors[] = ['field' => "lines[$i].productId", 'message' => 'Товар не найден.'];
                continue;
            }
            if (!$product->isActive()) {
                $errors[] = ['field' => "lines[$i].productId", 'message' => 'Товар снят с продажи.'];
                continue;
            }
            if (isset($seen[$id])) {
                $errors[] = ['field' => "lines[$i].productId", 'message' => 'Товар уже есть в заказе.'];
                continue;
            }
            $seen[$id] = true;
            $orderLine = new NewOrderLine();
            $orderLine->product = $product;
            $orderLine->quantity = (int) $line['quantity'];
            $data->lines[] = $orderLine;
        }

        if ($errors !== []) {
            throw ApiProblemException::validation($errors);
        }

        return $data;
    }
}
