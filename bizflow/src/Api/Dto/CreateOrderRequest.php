<?php

/*
 * Что это: DTO создания заказа через API (ЛР 8).
 * Что делает: Описывает customerId и позиции (productId, quantity) и правила их проверки.
 */

declare(strict_types=1);

namespace App\Api\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

/** POST /api/orders: клиент и позиции (тарифы, модули, услуги) по id. */
final class CreateOrderRequest
{
    public const int MAX_LINES = 20;
    public const int MAX_QUANTITY = 1000;

    #[Assert\NotNull(message: 'Укажите customerId.')]
    #[Assert\Positive(message: 'customerId — положительное число.')]
    public ?int $customerId = null;

    /** @var list<array<string, mixed>>|null элементы: {"productId": int, "quantity": int} */
    #[Assert\NotNull(message: 'Укажите позиции заказа.')]
    #[Assert\Count(min: 1, max: self::MAX_LINES, minMessage: 'Добавьте хотя бы одну позицию.', maxMessage: 'Не больше {{ limit }} позиций.')]
    #[Assert\All([
        new Assert\Collection(
            fields: [
                'productId' => [new Assert\NotNull(), new Assert\Type('integer'), new Assert\Positive()],
                'quantity' => [new Assert\NotNull(), new Assert\Type('integer'), new Assert\Range(min: 1, max: self::MAX_QUANTITY)],
            ],
            allowExtraFields: false,
            allowMissingFields: false,
        ),
    ])]
    #[OA\Property(
        type: 'array',
        items: new OA\Items(
            required: ['productId', 'quantity'],
            properties: [
                new OA\Property(property: 'productId', type: 'integer', example: 1),
                new OA\Property(property: 'quantity', type: 'integer', minimum: 1, maximum: self::MAX_QUANTITY, example: 2),
            ],
        ),
    )]
    public ?array $lines = null;
}
