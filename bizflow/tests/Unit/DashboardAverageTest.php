<?php

/*
 * Что это: Unit-тест среднего заказа (ЛР 5).
 * Что делает: Округление среднего чека до копейки и случай без заказов.
 */

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\DashboardService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('dashboard')]
final class DashboardAverageTest extends TestCase
{
    public function testAverageRoundsHalfUp(): void
    {
        self::assertSame(334, DashboardService::average(1001, 3)); // 333.67 -> 334
        self::assertSame(250, DashboardService::average(499, 2));  // 249.5 -> 250
        self::assertSame(100, DashboardService::average(300, 3));
    }

    public function testAverageWithoutOrdersIsZero(): void
    {
        self::assertSame(0, DashboardService::average(0, 0));
    }
}
