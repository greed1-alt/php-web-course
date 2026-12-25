<?php

/*
 * Что это: Тест панели управления ЛР 12.
 * Что делает: Свой период, ошибка в датах, прибыль и маржа видны только руководителю, заказы по статусам.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\LoginTrait;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Dashboard ЛР 12: свой период, заказы по статусам, прибыль и маржа только для руководителя. */
#[Group('dashboard')]
#[Group('authorization')]
final class DashboardManagementTest extends WebTestCase
{
    use LoginTrait;

    public function testCustomPeriod(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $client->request('GET', '/dashboard?period=custom&from=2026-08-01&to=2026-10-31');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#custom-period', '01.08.2026 — 31.10.2026');
        self::assertSame('2026-08-01', $client->getCrawler()->filter('#from')->attr('value'));
    }

    public function testBadCustomPeriodGives400(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $client->request('GET', '/dashboard?period=custom&from=2026-10-31&to=2026-08-01');

        self::assertResponseStatusCodeSame(400);
    }

    public function testManagerSeesProfitAndStatuses(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $crawler = $client->request('GET', '/dashboard?period=all');

        self::assertSelectorTextContains('#dashboard-stats', 'Валовая прибыль');
        self::assertSelectorTextContains('#dashboard-stats', 'Валовая маржа');
        self::assertSelectorTextContains('#dashboard-stats', 'Новых клиентов');
        self::assertCount(6, $crawler->filter('#orders-by-status tbody tr')); // все шесть статусов
    }

    public function testSalesDoesNotSeeProfit(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'sales@parsimony.test');
        $client->request('GET', '/dashboard?period=all');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('#dashboard-stats', 'Валовая прибыль');
        self::assertSelectorTextContains('#dashboard-stats', 'Выручка');
    }
}
