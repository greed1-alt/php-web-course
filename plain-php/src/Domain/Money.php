<?php

/*
 * Что это: Денежная сумма в копейках.
 * Что делает: Хранит деньги целым числом без float, разбирает строку «1250.50», умножает, считает процент с
 *   округлением и форматирует.
 */

declare(strict_types=1);

namespace App\Domain;

/**
 * Денежная сумма. Хранится целым числом копеек, чтобы избежать ошибок float.
 */
final readonly class Money
{
    public function __construct(public int $kopecks)
    {
    }

    public static function fromKopecks(int $kopecks): self
    {
        return new self($kopecks);
    }

    /**
     * Разбирает строку вида "1250", "1250.5", "1250,50" в копейки без float.
     */
    public static function fromString(string $value): self
    {
        $value = str_replace(',', '.', trim($value));
        if (!preg_match('/^-?\d+(\.\d{1,2})?$/', $value)) {
            throw new InvalidQuoteException('Цена должна быть числом с не более чем 2 знаками после запятой.');
        }

        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');
        [$rub, $kop] = array_pad(explode('.', $value), 2, '0');
        $kopecks = (int) $rub * 100 + (int) str_pad($kop, 2, '0');

        return new self($negative ? -$kopecks : $kopecks);
    }

    public function multiply(int $factor): self
    {
        return new self($this->kopecks * $factor);
    }

    /** Процент от суммы с математическим округлением до копейки (half up). */
    public function percent(int $percent): self
    {
        return new self(intdiv($this->kopecks * $percent + 50, 100));
    }

    public function subtract(self $other): self
    {
        return new self($this->kopecks - $other->kopecks);
    }

    public function format(): string
    {
        return sprintf('%d.%02d', intdiv($this->kopecks, 100), abs($this->kopecks % 100));
    }
}
