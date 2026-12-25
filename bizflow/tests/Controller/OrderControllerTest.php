<?php

/*
 * Что это: Функциональный тест страниц заказов.
 * Что делает: Список, фильтр по статусу, карточка заказа и ошибки параметров.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\OrderStatus;
use App\Repository\SalesOrderRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Tests\Support\LoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('crud')]
final class OrderControllerTest extends WebTestCase
{
    use LoginTrait;

    public function testFirstPageHasTenOrders(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $crawler = $client->request('GET', '/orders');

        self::assertResponseIsSuccessful();
        self::assertCount(10, $crawler->filter('#orders tbody tr'));
        self::assertSelectorTextContains('.pagination', 'Страница 1 из 5');
    }

    public function testSecondPage(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $first = $client->request('GET', '/orders')->filter('#orders tbody tr')->first()->text();
        $crawler = $client->request('GET', '/orders?page=2');

        self::assertResponseIsSuccessful();
        self::assertCount(10, $crawler->filter('#orders tbody tr'));
        self::assertNotSame($first, $crawler->filter('#orders tbody tr')->first()->text());
    }

    public function testPageAfterLastReturns404(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $client->request('GET', '/orders?page=6');

        self::assertResponseStatusCodeSame(404);
    }

    #[DataProvider('badParams')]
    public function testBadParamsReturn400(string $query): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $client->request('GET', '/orders?' . $query);

        self::assertResponseStatusCodeSame(400);
    }

    /** @return iterable<string, array{string}> */
    public static function badParams(): iterable
    {
        yield 'page=0' => ['page=0'];
        yield 'page=abc' => ['page=abc'];
        yield 'неизвестный статус' => ['status=deleted'];
    }

    public function testStatusFilter(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $crawler = $client->request('GET', '/orders?status=cancelled');

        self::assertResponseIsSuccessful();
        foreach ($crawler->filter('#orders tbody tr td:nth-child(3)') as $cell) {
            self::assertSame(OrderStatus::Cancelled->label(), trim($cell->textContent));
        }
    }

    public function testShowOrderWithItems(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $order = static::getContainer()->get(SalesOrderRepository::class)->findOneBy([]);
        $crawler = $client->request('GET', '/orders/' . $order->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Заказ ' . $order->getNumber());
        self::assertCount($order->getItems()->count(), $crawler->filter('#order-items tbody tr'));
    }

    public function testMissingOrderReturns404(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $client->request('GET', '/orders/999999');

        self::assertResponseStatusCodeSame(404);
    }
}
