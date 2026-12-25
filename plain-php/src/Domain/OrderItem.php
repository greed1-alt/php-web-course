<?php

/*
 * Что это: Позиция заказа (ЛР 2).
 * Что делает: Проверяет название, количество и цену позиции и считает её сумму.
 */

declare(strict_types=1);

namespace App\Domain;

/** Позиция заказа. Цена — целое число центов. */
final readonly class OrderItem
{
    public function __construct(
        public string $title,
        public int $quantity,
        public int $priceCents,
    ) {
        if (trim($title) === '' || mb_strlen($title) > 255) {
            throw new InvalidOrderException('Название позиции должно быть от 1 до 255 символов.');
        }
        if ($quantity <= 0) {
            throw new InvalidOrderException('Количество в позиции должно быть больше 0.');
        }
        if ($priceCents <= 0) {
            throw new InvalidOrderException('Цена позиции должна быть больше 0.');
        }
    }

    /** Создание из данных запроса (JSON или форма, где числа приходят строками). */
    public static function fromArray(mixed $raw): self
    {
        if (!is_array($raw)) {
            throw new InvalidOrderException('Позиция заказа должна быть объектом.');
        }

        return new self(
            is_string($raw['title'] ?? null) ? $raw['title'] : '',
            self::int($raw['quantity'] ?? null, 'quantity'),
            self::int($raw['price_cents'] ?? null, 'price_cents'),
        );
    }

    public function totalCents(): int
    {
        return $this->quantity * $this->priceCents;
    }

    private static function int(mixed $value, string $field): int
    {
        $int = filter_var($value, FILTER_VALIDATE_INT);
        if ($int === false) {
            throw new InvalidOrderException(sprintf('Поле "%s" должно быть целым числом.', $field));
        }

        return $int;
    }
}
