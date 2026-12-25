<?php

/*
 * Что это: Тест панели управления и каталога (ЛР 5).
 * Что делает: Показатели на /dashboard и список товаров из базы данных.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\LoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('dashboard')]
#[Group('crud')]
final class DashboardAndProductTest extends WebTestCase
{
    use LoginTrait;

    public function testDashboardShowsAllIndicators(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $crawler = $client->request('GET', '/dashboard');

        self::assertResponseIsSuccessful();
        foreach (['Клиентов', 'Заказов', 'Выручка', 'Средний заказ'] as $label) {
            self::assertSelectorTextContains('.stats', $label);
        }
        self::assertSelectorTextContains('.stats', '20'); // клиентов из фикстур
        self::assertSelectorTextContains('body', 'Крупнейшие клиенты');
        self::assertSelectorTextContains('body', 'Самые продаваемые товары');
        self::assertCount(10, $crawler->filter('section.card table tbody tr')); // 5 клиентов + 5 товаров
    }

    public function testProductsListFromDatabase(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $crawler = $client->request('GET', '/products');

        self::assertResponseIsSuccessful();
        self::assertCount(30, $crawler->filter('tbody tr'));
        self::assertSelectorTextContains('tbody', 'PB-001');
        self::assertSelectorTextContains('tbody', 'снят с продажи');
        self::assertSelectorTextContains('tbody', '375,00'); // PT-002: 4 500 ₽ за место в год = 375 ₽ в месяц
    }
}
