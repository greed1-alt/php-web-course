<?php

/*
 * Что это: Матрица прав (ЛР 6).
 * Что делает: Для каждой роли и каждой операции проверяет ожидаемый код ответа: 200, 302 или 403.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\OrderStatus;
use App\Entity\SalesOrder;
use App\Repository\ProductRepository;
use App\Repository\SalesOrderRepository;
use App\Tests\Support\LoginTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Матрица авторизации: 5 ролей × 7 операций = 35 проверок.
 * 302 у гостя — перенаправление на /login; 302 у сотрудника на POST — успешное действие и редирект.
 */
#[Group('authorization')]
final class AuthorizationMatrixTest extends WebTestCase
{
    use LoginTrait;

    private const array USERS = [
        'guest' => null,
        'ROLE_USER' => 'user@parsimony.test',
        'ROLE_SALES' => 'sales@parsimony.test',
        'ROLE_MANAGER' => 'manager@parsimony.test',
        'ROLE_ADMIN' => 'admin@parsimony.test',
    ];

    private const array OPERATIONS = [
        'dashboard', 'customers', 'create order', 'edit product', 'change status', 'delete order', 'user management',
        'management analytics',
    ];

    /** Ожидаемые коды в порядке OPERATIONS. */
    private const array EXPECTED = [
        'guest' => [302, 302, 302, 302, 302, 302, 302, 302],
        'ROLE_USER' => [403, 403, 403, 403, 403, 403, 403, 403],
        'ROLE_SALES' => [200, 200, 200, 403, 403, 403, 403, 403],
        'ROLE_MANAGER' => [200, 200, 200, 200, 302, 302, 403, 200],
        'ROLE_ADMIN' => [200, 200, 200, 200, 302, 302, 200, 200],
    ];

    /** @return iterable<string, array{string, string, int}> */
    public static function matrix(): iterable
    {
        foreach (self::EXPECTED as $role => $codes) {
            foreach (self::OPERATIONS as $i => $operation) {
                yield "$role → $operation" => [$role, $operation, $codes[$i]];
            }
        }
    }

    #[DataProvider('matrix')]
    public function testAccess(string $role, string $operation, int $expected): void
    {
        $client = static::createClient();
        if (self::USERS[$role] !== null) {
            $this->logIn($client, self::USERS[$role]);
        }
        $container = static::getContainer();
        $order = $container->get(SalesOrderRepository::class)->findByStatus(OrderStatus::New)[0];
        $product = $container->get(ProductRepository::class)->findOneBy(['sku' => 'PB-001']);
        $allowed = $expected !== 403 && $role !== 'guest';

        match ($operation) {
            'dashboard' => $client->request('GET', '/dashboard'),
            'customers' => $client->request('GET', '/customers'),
            'create order' => $client->request('GET', '/orders/new'),
            'edit product' => $client->request('GET', '/products/' . $product->getId() . '/edit'),
            'change status' => $client->request('POST', '/orders/' . $order->getId() . '/status', [
                'status' => OrderStatus::Confirmed->value, // new → confirmed — разрешённый переход
                '_token' => $allowed ? $this->tokenFromOrderPage($client, $order, '#status-form') : 'not-a-token',
            ]),
            'delete order' => $client->request('POST', '/orders/' . $order->getId() . '/delete', [
                '_token' => $allowed ? $this->tokenFromOrderPage($client, $order, '#delete-form') : 'not-a-token',
            ]),
            'user management' => $client->request('GET', '/admin/users'),
            'management analytics' => $client->request('GET', '/management/discount-simulator'),
        };

        self::assertResponseStatusCodeSame($expected);
        if ($role === 'guest') {
            self::assertResponseRedirects('/login');
        }
    }

    /** Разрешённое действие выполняется по-настоящему: CSRF-токен берётся из формы на странице заказа. */
    private function tokenFromOrderPage(KernelBrowser $client, SalesOrder $order, string $formSelector): string
    {
        $crawler = $client->request('GET', '/orders/' . $order->getId());

        return (string) $crawler->filter($formSelector . ' input[name="_token"]')->attr('value');
    }
}
