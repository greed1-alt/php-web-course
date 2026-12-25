<?php

/*
 * Что это: Unit-тест периодов панели (ЛР 12).
 * Что делает: 7/30/90 дней, свой период с включённым последним днём и отказ при неверных датах.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\DashboardService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** Периоды dashboard (ЛР 12): 7/30/90 дней и произвольный «с … по …». */
#[Group('dashboard')]
final class DashboardPeriodTest extends TestCase
{
    public function testPresetPeriods(): void
    {
        $today = new \DateTimeImmutable('2026-12-14');

        self::assertEquals([new \DateTimeImmutable('2026-12-07'), null], DashboardService::range('7', today: $today));
        self::assertEquals([new \DateTimeImmutable('2026-11-14'), null], DashboardService::range('30', today: $today));
        self::assertEquals([new \DateTimeImmutable('2026-09-15'), null], DashboardService::range('90', today: $today));
        self::assertSame([null, null], DashboardService::range('all'));
    }

    public function testCustomPeriodIncludesLastDay(): void
    {
        [$since, $until] = DashboardService::range('custom', '2026-10-01', '2026-10-31');

        self::assertSame('2026-10-01 00:00:00', $since->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-01 00:00:00', $until->format('Y-m-d H:i:s')); // «до», не включая
    }

    /** @return iterable<string, array{?string, ?string}> */
    public static function badCustomPeriods(): iterable
    {
        yield 'нет дат' => [null, null];
        yield 'неверный формат' => ['01.10.2026', '31.10.2026'];
        yield 'несуществующая дата' => ['2026-02-30', '2026-03-10'];
        yield '«с» позже «по»' => ['2026-10-31', '2026-10-01'];
        yield 'больше трёх лет' => ['2020-01-01', '2026-01-01'];
    }

    #[DataProvider('badCustomPeriods')]
    public function testBadCustomPeriodRejected(?string $from, ?string $to): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DashboardService::range('custom', $from, $to);
    }

    public function testUnknownPeriodRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DashboardService::range('999');
    }
}
