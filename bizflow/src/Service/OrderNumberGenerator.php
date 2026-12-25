<?php

/*
 * Что это: Генератор номеров заказов (ЛР 7).
 * Что делает: Создаёт номер вида PRS-2026-7KQ4MZ из года и 6 случайных символов.
 */

declare(strict_types=1);

namespace App\Service;

use Random\Randomizer;

/**
 * Номер заказа для клиента: PRS-2026-7KQ4MZ.
 * Год — из даты заказа, хвост — 6 случайных символов без похожих 0/O и 1/I.
 * Номер не раскрывает, сколько всего заказов (в отличие от id).
 */
final readonly class OrderNumberGenerator
{
    public const string PREFIX = 'PRS';
    private const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const int LENGTH = 6;

    private Randomizer $randomizer;

    /** В тестах и фикстурах передаётся Randomizer с фиксированным seed — номера повторяются. */
    public function __construct(?Randomizer $randomizer = null)
    {
        $this->randomizer = $randomizer ?? new Randomizer();
    }

    public function generate(\DateTimeImmutable $date): string
    {
        return sprintf('%s-%s-%s', self::PREFIX, $date->format('Y'), $this->randomizer->getBytesFromString(self::ALPHABET, self::LENGTH));
    }

    public static function isValid(string $number): bool
    {
        return preg_match('/^' . self::PREFIX . '-\d{4}-[' . self::ALPHABET . ']{' . self::LENGTH . '}$/', $number) === 1;
    }
}
