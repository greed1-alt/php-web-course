<?php

/*
 * Что это: API-тесты клиентов (ЛР 8).
 * Что делает: Список и поиск, создание и изменение, неверные параметры, неверный JSON, лишние поля, неверные
 *   данные и повторный email.
 */

declare(strict_types=1);

namespace App\Tests\Api;

use App\Repository\CustomerRepository;
use App\Tests\Support\ApiTestTrait;
use App\Tests\Support\LoginTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('api')]
#[Group('validation')]
final class CustomerApiTest extends WebTestCase
{
    use ApiTestTrait;
    use LoginTrait;

    public function testListHasDataAndMeta(): void
    {
        $client = $this->sales();
        $client->jsonRequest('GET', '/api/customers?limit=5');

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('application/json', (string) $client->getResponse()->headers->get('Content-Type'));
        $body = $this->json($client);
        self::assertCount(5, $body['data']);
        self::assertSame(['page' => 1, 'limit' => 5, 'total' => 20], $body['meta']);
        self::assertArrayNotHasKey('orders', $body['data'][0]); // связи не сериализуются
    }

    public function testSearchByCompany(): void
    {
        $client = $this->sales();
        $client->jsonRequest('GET', '/api/customers?search=' . urlencode('Север'));

        $body = $this->json($client);
        self::assertSame(1, $body['meta']['total']);
        self::assertSame('anna@example.com', $body['data'][0]['email']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function badQueries(): iterable
    {
        yield 'limit=100000' => ['limit=100000', 'limit'];
        yield 'limit=0' => ['limit=0', 'limit'];
        yield 'отрицательная page' => ['page=-1', 'page'];
        yield 'page не число' => ['page=abc', 'page'];
        yield 'сортировка по паролю' => ['sort=password', 'sort'];
        yield 'status не поддерживается' => ['status=new', 'status'];
    }

    #[DataProvider('badQueries')]
    public function testBadQueryParameters(string $query, string $field): void
    {
        $client = $this->sales();
        $client->jsonRequest('GET', '/api/customers?' . $query);

        $this->assertProblem($client, 400, $field);
    }

    public function testMissingCustomerReturns404(): void
    {
        $client = $this->sales();
        $client->jsonRequest('GET', '/api/customers/999999');

        $problem = $this->assertProblem($client, 404);
        self::assertSame('Клиент 999999 не найден.', $problem['detail']);
    }

    public function testCreateReturns201AndLocation(): void
    {
        $client = $this->sales();
        $client->jsonRequest('POST', '/api/customers', [
            'name' => 'Глеб Ярош', 'email' => 'Gleb@Parsimony.example', 'company' => 'ООО «Задачи»',
        ], $this->csrf($client));

        self::assertResponseStatusCodeSame(201);
        $body = $this->json($client);
        self::assertIsInt($body['id']);
        self::assertSame('gleb@parsimony.example', $body['email']);
        self::assertResponseHeaderSame('Location', '/api/customers/' . $body['id']);
        self::assertNotNull(static::getContainer()->get(CustomerRepository::class)->find($body['id']));
    }

    public function testInvalidEmail(): void
    {
        $client = $this->sales();
        $client->jsonRequest('POST', '/api/customers', ['name' => 'Клиент', 'email' => 'not-an-email'], $this->csrf($client));

        $this->assertProblem($client, 422, 'email');
    }

    public function testEmptyName(): void
    {
        $client = $this->sales();
        $client->jsonRequest('POST', '/api/customers', ['name' => '', 'email' => 'new@example.com'], $this->csrf($client));

        $this->assertProblem($client, 422, 'name');
    }

    public function testEmptyJsonObject(): void
    {
        $client = $this->sales();
        $this->rawRequest($client, 'POST', '/api/customers', '{}', 'application/json', $this->csrf($client));

        $problem = $this->assertProblem($client, 422);
        self::assertEqualsCanonicalizing(['name', 'email'], array_unique(array_column($problem['errors'], 'field')));
    }

    public function testWrongTypeOfValue(): void
    {
        $client = $this->sales();
        $client->jsonRequest('POST', '/api/customers', ['name' => 123, 'email' => 'typed@example.com'], $this->csrf($client));

        $this->assertProblem($client, 422, 'name');
    }

    public function testDuplicateEmailReturns409(): void
    {
        $client = $this->sales();
        $client->jsonRequest('POST', '/api/customers', ['name' => 'Двойник', 'email' => 'ivan@example.com'], $this->csrf($client));

        $this->assertProblem($client, 409, 'email');
    }

    public function testExtraFieldsRejected(): void
    {
        $client = $this->sales();
        $client->jsonRequest('POST', '/api/customers', ['name' => 'Клиент', 'email' => 'x@example.com', 'id' => 1, 'createdAt' => '2000-01-01'], $this->csrf($client));

        $problem = $this->assertProblem($client, 400);
        self::assertEqualsCanonicalizing(['id', 'createdAt'], array_column($problem['errors'], 'field'));
    }

    public function testBrokenJson(): void
    {
        $client = $this->sales();
        $this->rawRequest($client, 'POST', '/api/customers', '{"name": "Клиент", ', 'application/json', $this->csrf($client));

        $this->assertProblem($client, 400);
    }

    public function testJsonArrayInsteadOfObject(): void
    {
        $client = $this->sales();
        $this->rawRequest($client, 'POST', '/api/customers', '["name", "email"]', 'application/json', $this->csrf($client));

        $this->assertProblem($client, 400);
    }

    public function testWrongContentType(): void
    {
        $client = $this->sales();
        $this->rawRequest($client, 'POST', '/api/customers', 'name=Клиент&email=x@example.com', 'application/x-www-form-urlencoded', $this->csrf($client));

        $this->assertProblem($client, 415);
    }

    public function testPatchChangesOnlyGivenFields(): void
    {
        $client = $this->sales();
        $id = $this->customerId('petr@example.com');
        $client->jsonRequest('PATCH', '/api/customers/' . $id, ['phone' => '+7 900 000-00-00']);

        self::assertResponseIsSuccessful();
        $body = $this->json($client);
        self::assertSame('+7 900 000-00-00', $body['phone']);
        self::assertSame('Пётр Петров', $body['name']);
    }

    public function testPatchNullNameRejected(): void
    {
        $client = $this->sales();
        $client->jsonRequest('PATCH', '/api/customers/' . $this->customerId('petr@example.com'), ['name' => null]);

        $this->assertProblem($client, 422, 'name');
    }

    public function testPatchDuplicateEmailReturns409(): void
    {
        $client = $this->sales();
        $client->jsonRequest('PATCH', '/api/customers/' . $this->customerId('petr@example.com'), ['email' => 'ivan@example.com']);

        $this->assertProblem($client, 409, 'email');
    }

    public function testMethodNotAllowed(): void
    {
        $client = $this->sales();
        $client->jsonRequest('PUT', '/api/customers/' . $this->customerId('petr@example.com'), ['name' => 'X']);

        $this->assertProblem($client, 405);
    }

    public function testCreateWithoutCsrfTokenRejected(): void
    {
        $client = $this->sales();
        $client->jsonRequest('POST', '/api/customers', ['name' => 'Без токена', 'email' => 'no-token@example.com']);

        $problem = $this->assertProblem($client, 403);
        self::assertSame('Недействительный CSRF-токен.', $problem['detail']);
        self::assertNull(static::getContainer()->get(CustomerRepository::class)->findOneBy(['email' => 'no-token@example.com']));
    }

    public function testCreateWithForgedCsrfTokenRejected(): void
    {
        $client = $this->sales();
        $client->jsonRequest('POST', '/api/customers', ['name' => 'Подделка', 'email' => 'forged@example.com'], ['HTTP_X_CSRF_TOKEN' => 'forged-token']);

        $this->assertProblem($client, 403);
        self::assertNull(static::getContainer()->get(CustomerRepository::class)->findOneBy(['email' => 'forged@example.com']));
    }

    public function testListDoesNotNeedCsrfToken(): void
    {
        $client = $this->sales();
        $client->jsonRequest('GET', '/api/customers?search=' . urlencode('Север'));

        self::assertResponseIsSuccessful();
    }

    private function sales(): KernelBrowser
    {
        $client = static::createClient();
        $this->logIn($client, 'sales@parsimony.test');

        return $client;
    }

    private function customerId(string $email): int
    {
        return (int) static::getContainer()->get(CustomerRepository::class)->findOneBy(['email' => $email])->getId();
    }
}
