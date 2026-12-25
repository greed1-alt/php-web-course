<?php

/*
 * Что это: Функциональный тест страниц клиентов.
 * Что делает: Список, карточка, 404 для несуществующего клиента и неверных id, ошибки параметров.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Repository\CustomerRepository;
use App\Repository\SalesOrderRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Tests\Support\LoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

/** Список, поиск, сортировка и карточка клиента на данных из БД. */
#[Group('crud')]
final class CustomerControllerTest extends WebTestCase
{
    use LoginTrait;

    public function testListOpens(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $crawler = $client->request('GET', '/customers');

        self::assertResponseIsSuccessful();
        self::assertCount(20, $crawler->filter('tbody tr'));
    }

    public function testSearch(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $crawler = $client->request('GET', '/customers?search=анна');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('tbody tr'));
        self::assertSelectorTextContains('tbody', 'Анна Сидорова');
    }

    public function testSearchWithPercentIsLiteral(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $crawler = $client->request('GET', '/customers?search=' . urlencode('%'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('tbody', 'Клиенты не найдены.');
    }

    public function testSortByName(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $crawler = $client->request('GET', '/customers?sort=name');

        self::assertSame('Анна Сидорова', $crawler->filter('tbody tr')->first()->filter('td')->eq(1)->text());
    }

    public function testSortByEmail(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $crawler = $client->request('GET', '/customers?sort=email');

        self::assertSame('anna@example.com', $crawler->filter('tbody tr')->first()->filter('td')->eq(2)->text());
    }

    public function testSortNotInWhitelistRejected(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $client->request('GET', '/customers?sort=password');

        self::assertResponseStatusCodeSame(400);
    }

    public function testCustomerPageShowsOrders(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $container = static::getContainer();
        $customer = $container->get(CustomerRepository::class)->findOneBy(['email' => 'ivan@example.com']);
        $orders = $container->get(SalesOrderRepository::class)->findByCustomer($customer);

        $crawler = $client->request('GET', '/customers/' . $customer->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Иван Иванов');
        self::assertCount(count($orders), $crawler->filter('#customer-orders tbody tr'));
    }

    public function testCustomerWithoutOrders(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $customer = static::getContainer()->get(CustomerRepository::class)->findOneBy(['email' => 'svetlana@example.com']);
        $client->request('GET', '/customers/' . $customer->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#customer-orders', 'Заказов нет.');
    }

    public function testMissingCustomerReturns404(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $client->request('GET', '/customers/999999');

        self::assertResponseStatusCodeSame(404);
    }

    #[DataProvider('invalidIds')]
    public function testInvalidIdDoesNotMatchRoute(string $id): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $client->request('GET', '/customers/' . $id);

        self::assertResponseStatusCodeSame(404);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidIds(): iterable
    {
        yield 'ноль' => ['0'];
        yield 'отрицательный' => ['-1'];
        yield 'буквы' => ['abc'];
    }
}
