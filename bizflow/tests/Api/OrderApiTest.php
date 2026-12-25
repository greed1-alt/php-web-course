<?php

/*
 * Что это: API-тесты заказов (ЛР 8).
 * Что делает: Фильтр по статусу, скрытые поля, создание (201), неверные товары и клиент, смена статуса (200,
 *   409, 422, 403), удаление (204).
 */

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\OrderStatus;
use App\Repository\CustomerRepository;
use App\Repository\ProductRepository;
use App\Repository\SalesOrderRepository;
use App\Tests\Support\ApiTestTrait;
use App\Tests\Support\LoginTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('api')]
#[Group('order-transitions')]
final class OrderApiTest extends WebTestCase
{
    use ApiTestTrait;
    use LoginTrait;

    public function testListFilteredByStatus(): void
    {
        $client = $this->as('sales@parsimony.test');
        $client->jsonRequest('GET', '/api/orders?status=cancelled&limit=100');

        self::assertResponseIsSuccessful();
        $body = $this->json($client);
        self::assertNotEmpty($body['data']);
        self::assertSame([OrderStatus::Cancelled->value], array_values(array_unique(array_column($body['data'], 'status'))));
        self::assertSame(count($body['data']), $body['meta']['total']);
    }

    public function testUnknownStatusInQuery(): void
    {
        $client = $this->as('sales@parsimony.test');
        $client->jsonRequest('GET', '/api/orders?status=deleted');

        $this->assertProblem($client, 400, 'status');
    }

    public function testShowHidesInternalFields(): void
    {
        $client = $this->as('sales@parsimony.test');
        $client->jsonRequest('GET', '/api/orders/' . $this->orderId(OrderStatus::New));

        self::assertResponseIsSuccessful();
        $order = $this->json($client);
        self::assertMatchesRegularExpression('/^PRS-\d{4}-[A-Z2-9]{6}$/', $order['number']);
        self::assertNotEmpty($order['items']);
        foreach (['createdBy', 'manualDiscountPercent'] as $hidden) {
            self::assertArrayNotHasKey($hidden, $order);
        }
        self::assertArrayNotHasKey('costCents', $order['items'][0]['product']); // себестоимость — внутреннее поле
        self::assertArrayNotHasKey('email', $order['customer']);
    }

    public function testCreateReturns201WithId(): void
    {
        $client = $this->as('sales@parsimony.test');
        $client->jsonRequest('POST', '/api/orders', [
            'customerId' => $this->customerId('petr@example.com'),
            'lines' => [['productId' => $this->productId('PB-001'), 'quantity' => 2]],
        ]);

        self::assertResponseStatusCodeSame(201);
        $order = $this->json($client);
        self::assertIsInt($order['id']);
        self::assertResponseHeaderSame('Location', '/api/orders/' . $order['id']);
        self::assertSame('new', $order['status']);
        self::assertSame(20, $order['seatsTotal']);
        self::assertNotNull(static::getContainer()->get(SalesOrderRepository::class)->find($order['id']));
    }

    public function testCreateWithInactiveProduct(): void
    {
        $client = $this->as('sales@parsimony.test');
        $client->jsonRequest('POST', '/api/orders', [
            'customerId' => $this->customerId('petr@example.com'),
            'lines' => [['productId' => $this->productId('OP-028'), 'quantity' => 1]], // снят с продажи
        ]);

        $this->assertProblem($client, 422, 'lines[0].productId');
    }

    public function testCreateWithUnknownCustomer(): void
    {
        $client = $this->as('sales@parsimony.test');
        $client->jsonRequest('POST', '/api/orders', [
            'customerId' => 999999,
            'lines' => [['productId' => $this->productId('PB-001'), 'quantity' => 1]],
        ]);

        $this->assertProblem($client, 422, 'customerId');
    }

    public function testCreateWithoutLines(): void
    {
        $client = $this->as('sales@parsimony.test');
        $client->jsonRequest('POST', '/api/orders', ['customerId' => $this->customerId('petr@example.com'), 'lines' => []]);

        $problem = $this->assertProblem($client, 422, 'lines');
        self::assertSame('Добавьте хотя бы одну позицию.', $problem['errors'][0]['message']);
    }

    public function testLineWithExtraFieldRejected(): void
    {
        $client = $this->as('sales@parsimony.test');
        $client->jsonRequest('POST', '/api/orders', [
            'customerId' => $this->customerId('petr@example.com'),
            'lines' => [['productId' => $this->productId('PB-001'), 'quantity' => 1, 'unitPriceCents' => 1]],
        ]);

        $this->assertProblem($client, 422); // цену в заказ передать нельзя — она берётся из каталога
    }

    public function testManagerConfirmsNewOrder(): void
    {
        $client = $this->as('manager@parsimony.test');
        $id = $this->orderId(OrderStatus::New);
        $client->jsonRequest('PATCH', "/api/orders/$id/status", ['status' => 'confirmed']);

        self::assertResponseIsSuccessful();
        self::assertSame('confirmed', $this->json($client)['status']);
    }

    public function testForbiddenTransitionReturns409(): void
    {
        $client = $this->as('manager@parsimony.test');
        $id = $this->orderId(OrderStatus::New);
        $client->jsonRequest('PATCH', "/api/orders/$id/status", ['status' => 'completed']);

        $this->assertProblem($client, 409, 'status');
        self::assertSame(OrderStatus::New, static::getContainer()->get(SalesOrderRepository::class)->find($id)->getStatus());
    }

    public function testUnknownStatusValueReturns422(): void
    {
        $client = $this->as('manager@parsimony.test');
        $client->jsonRequest('PATCH', '/api/orders/' . $this->orderId(OrderStatus::New) . '/status', ['status' => 'deleted']);

        $this->assertProblem($client, 422, 'status');
    }

    public function testSalesCannotChangeStatus(): void
    {
        $client = $this->as('sales@parsimony.test');
        $client->jsonRequest('PATCH', '/api/orders/' . $this->orderId(OrderStatus::New) . '/status', ['status' => 'confirmed']);

        $this->assertProblem($client, 403);
    }

    public function testManagerDeletesNewOrder(): void
    {
        $client = $this->as('manager@parsimony.test');
        $id = $this->orderId(OrderStatus::New);
        $client->jsonRequest('DELETE', "/api/orders/$id");

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', (string) $client->getResponse()->getContent());
        self::assertNull(static::getContainer()->get(SalesOrderRepository::class)->find($id));
    }

    public function testMissingOrderReturns404(): void
    {
        $client = $this->as('sales@parsimony.test');
        $client->jsonRequest('GET', '/api/orders/999999');

        $this->assertProblem($client, 404);
    }

    private function as(string $email): KernelBrowser
    {
        $client = static::createClient();
        $this->logIn($client, $email);

        return $client;
    }

    private function orderId(OrderStatus $status): int
    {
        return (int) static::getContainer()->get(SalesOrderRepository::class)->findByStatus($status)[0]->getId();
    }

    private function customerId(string $email): int
    {
        return (int) static::getContainer()->get(CustomerRepository::class)->findOneBy(['email' => $email])->getId();
    }

    private function productId(string $sku): int
    {
        return (int) static::getContainer()->get(ProductRepository::class)->findOneBy(['sku' => $sku])->getId();
    }
}
