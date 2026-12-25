<?php

/*
 * Что это: Unit-тест генератора номеров (ЛР 7).
 * Что делает: Формат номера, повторяемость с seed и уникальность.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\OrderNumberGenerator;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use PHPUnit\Framework\Attributes\Group;

#[Group('pricing')]
final class OrderNumberGeneratorTest extends TestCase
{
    public function testFormat(): void
    {
        $number = (new OrderNumberGenerator())->generate(new \DateTimeImmutable('2026-12-14'));

        self::assertMatchesRegularExpression('/^PRS-2026-[A-Z2-9]{6}$/', $number);
        self::assertTrue(OrderNumberGenerator::isValid($number));
    }

    public function testSameSeedGivesSameNumbers(): void
    {
        $date = new \DateTimeImmutable('2026-12-14');
        $a = new OrderNumberGenerator(new Randomizer(new Mt19937(42)));
        $b = new OrderNumberGenerator(new Randomizer(new Mt19937(42)));

        self::assertSame($a->generate($date), $b->generate($date));
    }

    public function testNumbersDiffer(): void
    {
        $generator = new OrderNumberGenerator();
        $numbers = [];
        for ($i = 0; $i < 100; ++$i) {
            $numbers[] = $generator->generate(new \DateTimeImmutable());
        }

        self::assertCount(100, array_unique($numbers));
    }

    public function testInvalidNumbers(): void
    {
        self::assertFalse(OrderNumberGenerator::isValid('PRS-2026-0000O1')); // 0 и O исключены из алфавита
        self::assertFalse(OrderNumberGenerator::isValid('42'));
    }
}
