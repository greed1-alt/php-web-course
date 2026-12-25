<?php

/*
 * Что это: API-тесты доступа и каталога (ЛР 8).
 * Что делает: Гость — 401, ROLE_USER — 403, каталог без себестоимости, фильтр снятых товаров, 404 и
 *   публичность OpenAPI.
 */

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTestTrait;
use App\Tests\Support\LoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('api')]
#[Group('authorization')]
final class AccessAndProductApiTest extends WebTestCase
{
    use ApiTestTrait;
    use LoginTrait;

    public function testGuestGets401InsteadOfRedirect(): void
    {
        $client = static::createClient();
        $client->jsonRequest('GET', '/api/customers');

        $this->assertProblem($client, 401);
    }

    public function testRoleUserGets403(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'user@parsimony.test');
        $client->jsonRequest('GET', '/api/orders');

        $this->assertProblem($client, 403);
    }

    public function testProductsHideCost(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $client->jsonRequest('GET', '/api/products?search=PB-001');

        self::assertResponseIsSuccessful();
        $product = $this->json($client)['data'][0];
        self::assertSame('PB-001', $product['sku']);
        self::assertSame(10, $product['seats']);
        self::assertSame('year', $product['billingPeriod']);
        self::assertArrayHasKey('seatPerMonthCents', $product);
        self::assertArrayNotHasKey('costCents', $product);
        self::assertArrayNotHasKey('marginCents', $product);
    }

    public function testInactiveProductsFilter(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $client->jsonRequest('GET', '/api/products?status=inactive');

        self::assertResponseIsSuccessful();
        $body = $this->json($client);
        self::assertSame(3, $body['meta']['total']);
        self::assertSame([false], array_values(array_unique(array_column($body['data'], 'active'))));
    }

    public function testMissingProductReturns404(): void
    {
        $client = static::createClient();
        $this->logIn($client);
        $client->jsonRequest('GET', '/api/products/999999');

        $this->assertProblem($client, 404);
    }

    public function testOpenApiDocumentIsPublic(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/doc.json');

        self::assertResponseIsSuccessful();
        $doc = $this->json($client);
        foreach (['/api/customers', '/api/customers/{id}', '/api/orders', '/api/orders/{id}', '/api/orders/{id}/status', '/api/products', '/api/products/{id}'] as $path) {
            self::assertArrayHasKey($path, $doc['paths']);
        }
        foreach (['Customer', 'CreateCustomerRequest', 'SalesOrder', 'CreateOrderRequest', 'ApiError'] as $schema) {
            self::assertArrayHasKey($schema, $doc['components']['schemas']);
        }
    }
}
