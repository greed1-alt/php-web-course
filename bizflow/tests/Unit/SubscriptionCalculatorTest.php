<?php

/*
 * Что это: Unit-тест калькулятора подписки.
 * Что делает: Подбор тарифа, совпадение с каталогом, расчёт за неполный год, скидка за срок, подсказка и
 *   неверный ввод.
 */

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\SubscriptionCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('pricing')]
final class SubscriptionCalculatorTest extends TestCase
{
    private SubscriptionCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new SubscriptionCalculator();
    }

    /** @return iterable<string, array{int, string}> */
    public static function seatsToPlan(): iterable
    {
        yield '1 место' => [1, 'team'];
        yield '9 мест' => [9, 'team'];
        yield '10 мест' => [10, 'business'];
        yield '49 мест' => [49, 'business'];
        yield '50 мест' => [50, 'enterprise'];
    }

    #[DataProvider('seatsToPlan')]
    public function testPlanIsChosenBySeats(int $seats, string $plan): void
    {
        self::assertSame($plan, $this->calculator->quote($seats, 12)->plan);
    }

    public function testBusinessForTenSeatsMatchesCatalog(): void
    {
        // PB-001 «Parsimony Business — 10 мест на год» — 10 000 ₽
        $quote = $this->calculator->quote(10, 12);

        self::assertSame(1_000_000, $quote->subtotalCents);
        self::assertSame(0, $quote->discountCents);
        self::assertSame(1_000_000, $quote->totalCents);
        self::assertSame(8_333, $quote->seatPerMonthCents); // 83,33 ₽
    }

    public function testPartialYearIsProportional(): void
    {
        // Team: 4 500 ₽ за место в год = 375 ₽ в месяц; 3 места × 6 месяцев = 6 750 ₽
        self::assertSame(675_000, $this->calculator->quote(3, 6, 'team')->totalCents);
    }

    public function testLongTermDiscount(): void
    {
        $quote = $this->calculator->quote(10, 24);

        self::assertSame(2_000_000, $quote->subtotalCents);
        self::assertSame(200_000, $quote->discountCents);
        self::assertSame(1_800_000, $quote->totalCents);
    }

    public function testSuggestsCheaperPlan(): void
    {
        // 8 мест в Team на год — 36 000 ₽, а Business на 10 мест — 10 000 ₽
        $suggestion = $this->calculator->quote(8, 12, 'team')->suggestion;

        self::assertNotNull($suggestion);
        self::assertSame('business', $suggestion->plan);
        self::assertSame(10, $suggestion->seats);
        self::assertSame(1_000_000, $suggestion->totalCents);
        self::assertSame(2_600_000, $suggestion->savingCents);
    }

    public function testNoSuggestionWhenPlanIsAlreadyCheapest(): void
    {
        // 1 место в Team — 4 500 ₽, Business на 10 мест дороже
        self::assertNull($this->calculator->quote(1, 12)->suggestion);
    }

    /** @return iterable<string, array{int, int, string|null}> */
    public static function invalidInput(): iterable
    {
        yield '0 мест' => [0, 12, null];
        yield 'слишком много мест' => [1001, 12, null];
        yield '0 месяцев' => [10, 0, null];
        yield '37 месяцев' => [10, 37, null];
        yield 'неизвестный тариф' => [10, 12, 'gold'];
        yield 'мест мало для Enterprise' => [5, 12, 'enterprise'];
        yield 'мест много для Team' => [20, 12, 'team'];
    }

    #[DataProvider('invalidInput')]
    public function testRejectsInvalidInput(int $seats, int $months, ?string $plan): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->calculator->quote($seats, $months, $plan);
    }
}
