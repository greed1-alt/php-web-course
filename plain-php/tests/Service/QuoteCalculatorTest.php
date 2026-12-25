<?php

/*
 * Что это: Unit-тест калькулятора стоимости.
 * Что делает: Проверяет обычный расчёт, нулевую и максимальную скидку, минимальные значения, округление и цены
 *   с копейками.
 */

declare(strict_types=1);

namespace App\Tests\Service;

use App\Domain\InvalidQuoteException;
use App\Domain\Money;
use App\Service\QuoteCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuoteCalculatorTest extends TestCase
{
    private QuoteCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new QuoteCalculator();
    }

    public function testRegularCalculation(): void
    {
        // 10 × 1250.00 = 12500.00; скидка 7% = 875.00; итого 11625.00
        $q = $this->calculator->calculate(10, Money::fromString('1250'), 7);

        self::assertSame(1_250_000, $q->subtotal->kopecks);
        self::assertSame(87_500, $q->discountAmount->kopecks);
        self::assertSame(1_162_500, $q->total->kopecks);
        self::assertSame('11625.00', $q->total->format());
    }

    public function testZeroDiscount(): void
    {
        $q = $this->calculator->calculate(3, Money::fromString('100'), 0);

        self::assertSame(0, $q->discountAmount->kopecks);
        self::assertSame(30_000, $q->total->kopecks);
    }

    public function testMaxDiscount50(): void
    {
        $q = $this->calculator->calculate(2, Money::fromString('100'), 50);

        self::assertSame(10_000, $q->discountAmount->kopecks);
        self::assertSame(10_000, $q->total->kopecks);
    }

    public function testMinimalValidValues(): void
    {
        $q = $this->calculator->calculate(1, Money::fromKopecks(1), 0);

        self::assertSame(1, $q->total->kopecks);
    }

    public function testRoundingHalfUp(): void
    {
        // 0.10 × 1 со скидкой 5% = 0.5 коп. → округляется до 1 коп.
        $q = $this->calculator->calculate(1, Money::fromString('0.10'), 5);
        self::assertSame(1, $q->discountAmount->kopecks);
        self::assertSame(9, $q->total->kopecks);

        // 0.33 × 1 со скидкой 7% = 2.31 коп. → 2 коп.
        $q = $this->calculator->calculate(1, Money::fromString('0.33'), 7);
        self::assertSame(2, $q->discountAmount->kopecks);
        self::assertSame(31, $q->total->kopecks);
    }

    public function testPriceWithKopecks(): void
    {
        $q = $this->calculator->calculate(3, Money::fromString('19,99'), 10);

        self::assertSame(5_997, $q->subtotal->kopecks);
        self::assertSame(600, $q->discountAmount->kopecks); // 599.7 → 600
        self::assertSame(5_397, $q->total->kopecks);
    }

    /** @return iterable<string, array{int, int, int}> */
    public static function invalidProvider(): iterable
    {
        yield 'quantity = 0' => [0, 125_000, 7];
        yield 'quantity < 0' => [-1, 125_000, 7];
        yield 'отрицательная цена' => [10, -100, 7];
        yield 'нулевая цена' => [10, 0, 7];
        yield 'discount > 50' => [10, 125_000, 51];
        yield 'discount < 0' => [10, 125_000, -1];
    }

    #[DataProvider('invalidProvider')]
    public function testInvalidInputThrows(int $qty, int $priceKopecks, int $discount): void
    {
        $this->expectException(InvalidQuoteException::class);

        $this->calculator->calculate($qty, Money::fromKopecks($priceKopecks), $discount);
    }

    public function testInvalidPriceStringThrows(): void
    {
        $this->expectException(InvalidQuoteException::class);

        Money::fromString('12.345');
    }
}
