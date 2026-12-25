<?php

/*
 * Что это: DTO смены статуса через API (ЛР 8).
 * Что делает: Принимает новый статус и проверяет, что такой статус существует.
 */

declare(strict_types=1);

namespace App\Api\Dto;

use App\Entity\OrderStatus;
use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

/** PATCH /api/orders/{id}/status */
final class ChangeOrderStatusRequest
{
    #[Assert\NotBlank(message: 'Укажите status.')]
    #[Assert\Choice(callback: [self::class, 'values'], message: 'Неизвестный статус. Допустимые: {{ choices }}.')]
    #[OA\Property(type: 'string', enum: ['new', 'confirmed', 'paid', 'shipped', 'completed', 'cancelled'], example: 'confirmed')]
    public ?string $status = null;

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases());
    }

    public function toStatus(): OrderStatus
    {
        return OrderStatus::from((string) $this->status);
    }
}
